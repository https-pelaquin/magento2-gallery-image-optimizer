<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Model;

use Exception;
use Pelaquin\GalleryImageOptimizer\Api\OptimizationSchedulerInterface;
use Pelaquin\GalleryImageOptimizer\Model\Exception\ImageOptimizerException;
use Pelaquin\GalleryImageOptimizer\Model\Provider\Pool;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\File\Mime;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Driver\File;

class OptimizationScheduler implements OptimizationSchedulerInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly Pool $providerPool,
        private readonly JobRepository $jobRepository,
        private readonly Filesystem $filesystem,
        private readonly File $file,
        private readonly Mime $mime
    ) {
    }

    public function schedule(string $absolutePath, ?int $storeId = null): bool
    {
        if (!$this->config->isEnabled($storeId)) {
            return false;
        }

        if (!$this->config->usesLocalMediaStorage()) {
            throw new ImageOptimizerException(
                __('the configured media storage is not supported.'),
                ImageOptimizerException::CATEGORY_CONFIGURATION,
                '',
                ['stage' => 'media_storage_validation']
            );
        }

        $providerCode = $this->config->getProviderCode($storeId);

        try {
            $provider = $this->providerPool->get($providerCode);
        } catch (Exception $exception) {
            throw new ImageOptimizerException(
                __('the selected provider is not available.'),
                ImageOptimizerException::CATEGORY_CONFIGURATION,
                $providerCode,
                ['provider' => $providerCode, 'stage' => 'scheduling'],
                $exception
            );
        }

        try {
            $realPath = $this->file->getRealPath($absolutePath);
            $mediaDirectory = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);
            $realMediaRoot = $this->file->getRealPath($mediaDirectory->getAbsolutePath());

            if (!is_string($realPath)
                || !is_string($realMediaRoot)
                || $realPath === ''
                || $realMediaRoot === ''
                || !str_starts_with(
                    $realPath,
                    rtrim($realMediaRoot, '/\\') . DIRECTORY_SEPARATOR
                )
            ) {
                throw new Exception('The uploaded file is outside the media directory.');
            }

            $mimeType = $this->normalizeMimeType($this->mime->getMimeType($realPath));
            if (!str_starts_with($mimeType, 'image/')) {
                return false;
            }

            $this->assertWithinLimits($realPath, $storeId, $providerCode);

            if (!$provider->supports($mimeType)) {
                throw new ImageOptimizerException(
                    __('the image format %1 is not supported.', $mimeType),
                    ImageOptimizerException::CATEGORY_UNSUPPORTED,
                    $providerCode,
                    [
                        'provider' => $providerCode,
                        'mime_type' => $mimeType,
                        'stage' => 'scheduling'
                    ]
                );
            }

            $relativePath = ltrim(
                str_replace('\\', '/', $mediaDirectory->getRelativePath($realPath)),
                '/'
            );
            $contentHash = hash_file('sha256', $realPath);
            $mediaHash = hash_file('sha1', $realPath);
            if (!is_string($contentHash) || !is_string($mediaHash)) {
                throw new ImageOptimizerException(
                    __('the original image could not be read.'),
                    ImageOptimizerException::CATEGORY_FILE,
                    $providerCode,
                    ['stage' => 'hash_original']
                );
            }

            if ($this->jobRepository->hasScheduledOrOptimized($relativePath, $contentHash)) {
                return false;
            }

            if ($this->jobRepository->countActiveJobs() >= $this->config->getMaxPendingJobs($storeId)) {
                throw new ImageOptimizerException(
                    __('the image optimization queue is full.'),
                    ImageOptimizerException::CATEGORY_QUEUE,
                    $providerCode,
                    ['stage' => 'queue_limit']
                );
            }

            return $this->jobRepository->schedule(
                $relativePath,
                $contentHash,
                $mediaHash,
                $storeId,
                $providerCode
            );
        } catch (ImageOptimizerException $exception) {
            throw $exception;
        } catch (Exception $exception) {
            throw new ImageOptimizerException(
                __('the image optimization could not be scheduled.'),
                ImageOptimizerException::CATEGORY_QUEUE,
                $providerCode,
                ['stage' => 'scheduling'],
                $exception
            );
        }
    }

    private function normalizeMimeType(string $mimeType): string
    {
        return strtolower(trim(explode(';', $mimeType, 2)[0]));
    }

    private function assertWithinLimits(string $path, ?int $storeId, string $providerCode): void
    {
        $stat = $this->file->stat($path);
        $size = (int)($stat['size'] ?? 0);
        if ($size < 1 || $size > $this->config->getMaxInputBytes($storeId)) {
            throw new ImageOptimizerException(
                __('the image exceeds the configured safety limit.'),
                ImageOptimizerException::CATEGORY_LIMIT,
                $providerCode,
                ['stage' => 'input_size_validation', 'file_size' => $size]
            );
        }

        set_error_handler(static fn(): bool => true, E_WARNING);
        try {
            $dimensions = getimagesize($path);
        } finally {
            restore_error_handler();
        }

        $pixels = is_array($dimensions) ? (int)$dimensions[0] * (int)$dimensions[1] : 0;
        if ($pixels < 1 || $pixels > $this->config->getMaxPixels($storeId)) {
            throw new ImageOptimizerException(
                __('the image exceeds the configured safety limit.'),
                ImageOptimizerException::CATEGORY_LIMIT,
                $providerCode,
                ['stage' => 'input_pixel_validation', 'pixels' => $pixels]
            );
        }
    }
}
