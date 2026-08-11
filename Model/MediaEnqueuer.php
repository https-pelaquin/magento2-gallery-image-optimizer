<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Model;

use InvalidArgumentException;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Driver\File;
use Pelaquin\GalleryImageOptimizer\Model\Data\MediaEnqueueResult;
use Pelaquin\GalleryImageOptimizer\Model\Exception\ImageOptimizerException;
use Psr\Log\LoggerInterface;
use Throwable;

class MediaEnqueuer
{
        private const SUPPORTED_EXTENSIONS = ['avif', 'jpeg', 'jpg', 'png', 'webp'];
        private const EXCLUDED_DIRECTORIES = [
                '.renditions',
                'cache',
                'captcha',
                'catalog/category/cache',
                'catalog/product/cache',
                'import',
                'tmp',
                'wysiwyg/.thumbs'
        ];
        private const MAX_REPORTED_MESSAGES = 20;

        public function __construct(
                private readonly OptimizationScheduler $scheduler,
                private readonly Config $config,
                private readonly Filesystem $filesystem,
                private readonly File $file,
                private readonly LoggerInterface $logger
        ) {
        }

        public function enqueue(
                string $relativeDirectory = '',
                int $maximumQueuedImages = 0,
                bool $includeGenerated = false
        ): MediaEnqueueResult {
                if (!$this->config->isEnabled(null)) {
                        throw new InvalidArgumentException('The Image Optimizer module is disabled in Default Config.');
                }

                if (!$this->config->usesLocalMediaStorage()) {
                        throw new InvalidArgumentException('The configured media storage is not supported.');
                }

                if ($maximumQueuedImages < 0) {
                        throw new InvalidArgumentException('The enqueue limit cannot be negative.');
                }

                [$mediaRoot, $targetDirectory] = $this->resolveTargetDirectory($relativeDirectory);
                $directories = [$targetDirectory];
                $visitedDirectories = [];
                $visitedFiles = 0;
                $eligibleImages = 0;
                $queuedImages = 0;
                $knownImages = 0;
                $rejectedImages = 0;
                $failedImages = 0;
                $queueFull = false;
                $messages = [];

                while ($directories !== []) {
                        $directory = array_pop($directories);
                        if (isset($visitedDirectories[$directory])) {
                                continue;
                        }
                        $visitedDirectories[$directory] = true;

                        foreach ($this->file->readDirectory($directory) as $path) {
                                $realPath = $this->file->getRealPath($path);
                                if (!is_string($realPath) || !$this->isInsideMediaRoot($realPath, $mediaRoot)) {
                                        $failedImages++;
                                        $this->addMessage($messages, $path . ': path outside pub/media or unreadable.');
                                        continue;
                                }

                                $relativePath = $this->getRelativePath($realPath, $mediaRoot);
                                if ($this->file->isDirectory($realPath)) {
                                        if ($includeGenerated || !$this->isExcludedDirectory($relativePath)) {
                                                $directories[] = $realPath;
                                        }
                                        continue;
                                }

                                if (!$this->file->isFile($realPath)) {
                                        continue;
                                }

                                $visitedFiles++;
                                if (!$this->hasSupportedExtension($realPath)) {
                                        continue;
                                }
                                $eligibleImages++;

                                try {
                                        if ($this->scheduler->schedule($realPath)) {
                                                $queuedImages++;
                                        } else {
                                                $knownImages++;
                                        }
                                } catch (ImageOptimizerException $exception) {
                                        if ($this->isQueueLimitException($exception)) {
                                                $queueFull = true;
                                                break 2;
                                        }

                                        if (in_array(
                                                $exception->getCategory(),
                                                [
                                                        ImageOptimizerException::CATEGORY_FILE,
                                                        ImageOptimizerException::CATEGORY_LIMIT,
                                                        ImageOptimizerException::CATEGORY_UNSUPPORTED
                                                ],
                                                true
                                        )) {
                                                $rejectedImages++;
                                        } else {
                                                $failedImages++;
                                                $this->logger->warning(
                                                        'An existing media image could not be scheduled.',
                                                        [
                                                                'file' => $relativePath,
                                                                'category' => $exception->getCategory(),
                                                                'exception' => $exception
                                                        ]
                                                );
                                        }
                                        $this->addMessage($messages, $relativePath . ': ' . $exception->getMessage());
                                } catch (Throwable $exception) {
                                        $failedImages++;
                                        $this->addMessage(
                                                $messages,
                                                $relativePath . ': unexpected scheduling failure.'
                                        );
                                        $this->logger->error(
                                                'An existing media image could not be scheduled.',
                                                ['file' => $relativePath, 'exception' => $exception]
                                        );
                                }

                                if ($maximumQueuedImages > 0 && $queuedImages >= $maximumQueuedImages) {
                                        break 2;
                                }
                        }
                }

                return new MediaEnqueueResult(
                        $visitedFiles,
                        $eligibleImages,
                        $queuedImages,
                        $knownImages,
                        $rejectedImages,
                        $failedImages,
                        $queueFull,
                        $messages
                );
        }

        private function resolveTargetDirectory(string $relativeDirectory): array
        {
                if (str_contains($relativeDirectory, "\0")) {
                        throw new InvalidArgumentException('The media path is invalid.');
                }

                $normalizedDirectory = trim(str_replace('\\', '/', $relativeDirectory), '/');
                if (preg_match('#(^|/)\.\.(/|$)#', $normalizedDirectory) === 1) {
                        throw new InvalidArgumentException('The media path cannot leave pub/media.');
                }

                $mediaDirectory = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);
                $mediaRoot = $this->file->getRealPath($mediaDirectory->getAbsolutePath());
                $targetDirectory = $this->file->getRealPath(
                        $mediaDirectory->getAbsolutePath($normalizedDirectory)
                );
                if (!is_string($mediaRoot)
                        || !is_string($targetDirectory)
                        || !$this->file->isDirectory($targetDirectory)
                        || !$this->isInsideMediaRoot($targetDirectory, $mediaRoot, true)
                ) {
                        throw new InvalidArgumentException('The selected directory does not exist inside pub/media.');
                }

                return [rtrim($mediaRoot, '/\\'), rtrim($targetDirectory, '/\\')];
        }

        private function isInsideMediaRoot(string $path, string $mediaRoot, bool $allowRoot = false): bool
        {
                $normalizedRoot = rtrim(str_replace('\\', '/', $mediaRoot), '/');
                $normalizedPath = str_replace('\\', '/', $path);

                return ($allowRoot && $normalizedPath === $normalizedRoot)
                        || str_starts_with($normalizedPath, $normalizedRoot . '/');
        }

        private function getRelativePath(string $path, string $mediaRoot): string
        {
                $normalizedRoot = rtrim(str_replace('\\', '/', $mediaRoot), '/');
                $normalizedPath = str_replace('\\', '/', $path);

                return ltrim(substr($normalizedPath, strlen($normalizedRoot)), '/');
        }

        private function isExcludedDirectory(string $relativePath): bool
        {
                foreach (self::EXCLUDED_DIRECTORIES as $excludedDirectory) {
                        if ($relativePath === $excludedDirectory
                                || str_starts_with($relativePath, $excludedDirectory . '/')
                        ) {
                                return true;
                        }
                }

                return str_contains('/' . $relativePath . '/', '/.thumbs/');
        }

        private function hasSupportedExtension(string $path): bool
        {
                $extensionPosition = strrpos($path, '.');
                $extension = $extensionPosition === false ? '' : substr($path, $extensionPosition + 1);

                return in_array(strtolower($extension), self::SUPPORTED_EXTENSIONS, true);
        }

        private function isQueueLimitException(ImageOptimizerException $exception): bool
        {
                return $exception->getCategory() === ImageOptimizerException::CATEGORY_QUEUE
                        && ($exception->getLogContext()['stage'] ?? '') === 'queue_limit';
        }

        private function addMessage(array &$messages, string $message): void
        {
                if (count($messages) < self::MAX_REPORTED_MESSAGES) {
                        $messages[] = $message;
                }
        }
}
