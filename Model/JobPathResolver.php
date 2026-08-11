<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Model;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadInterface;
use Magento\Framework\Filesystem\Driver\File;

class JobPathResolver
{
    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly ResourceConnection $resourceConnection,
        private readonly File $file
    ) {
    }

    public function resolve(array $job): ?string
    {
        $originalPath = $this->normalizePath((string)$job['file_path']);
        if ($originalPath === null) {
            return null;
        }

        $mediaDirectory = $this->getMediaDirectory();
        if ($mediaDirectory->isFile($originalPath)) {
            return $this->matchesHash($mediaDirectory, $originalPath, (string)$job['content_hash'])
                ? $originalPath
                : null;
        }

        foreach ($this->getMovedPathCandidates($job, $originalPath) as $candidate) {
            if ($mediaDirectory->isFile($candidate)
                && $this->matchesHash($mediaDirectory, $candidate, (string)$job['content_hash'])
            ) {
                return $candidate;
            }
        }

        return null;
    }

    public function resolveOptimized(array $job): ?string
    {
        $resolvedPath = $this->normalizePath((string)($job['resolved_path'] ?? ''));
        $optimizedHash = (string)($job['optimized_hash'] ?? '');
        if ($resolvedPath === null || $optimizedHash === '') {
            return null;
        }

        $mediaDirectory = $this->getMediaDirectory();

        return $mediaDirectory->isFile($resolvedPath)
            && $this->matchesHash($mediaDirectory, $resolvedPath, $optimizedHash)
            ? $resolvedPath
            : null;
    }

    private function getMovedPathCandidates(array $job, string $originalPath): array
    {
        // Uploads de produto podem sair da pasta tmp antes da execução do cron.
        $candidates = [];
        if (str_contains($originalPath, '/tmp/')) {
            $candidates[] = preg_replace('#/tmp/#', '/', $originalPath, 1);
        }

        $connection = $this->resourceConnection->getConnection();
        $mediaGalleryTable = $this->resourceConnection->getTableName('media_gallery_asset');
        if ($connection->isTableExists($mediaGalleryTable)) {
            $select = $connection->select()
                ->from($mediaGalleryTable, ['path'])
                ->where('hash = ?', (string)$job['media_hash'])
                ->limit(20);
            $candidates = array_merge($candidates, $connection->fetchCol($select));
        }

        $productGalleryTable = $this->resourceConnection->getTableName(
            'catalog_product_entity_media_gallery'
        );
        if ($connection->isTableExists($productGalleryTable)) {
            $select = $connection->select()
                ->from($productGalleryTable, ['value'])
                ->where(
                    $connection->prepareSqlCondition(
                        'value',
                        ['like' => '%/' . basename($originalPath)]
                    )
                )
                ->limit(20);

            foreach ($connection->fetchCol($select) as $productPath) {
                $candidates[] = 'catalog/product/' . ltrim((string)$productPath, '/');
            }
        }

        $normalizedCandidates = [];
        foreach ($candidates as $candidate) {
            $normalizedCandidate = $this->normalizePath((string)$candidate);
            if ($normalizedCandidate !== null) {
                $normalizedCandidates[$normalizedCandidate] = $normalizedCandidate;
            }
        }

        return array_values($normalizedCandidates);
    }

    private function matchesHash(
        ReadInterface $mediaDirectory,
        string $relativePath,
        string $expectedHash
    ): bool {
        $absolutePath = $mediaDirectory->getAbsolutePath($relativePath);
        if (!$this->isContainedMediaPath($mediaDirectory, $absolutePath)) {
            return false;
        }

        $hash = hash_file('sha256', $absolutePath);

        return is_string($hash) && hash_equals($expectedHash, $hash);
    }

    private function normalizePath(string $path): ?string
    {
        $path = ltrim(str_replace('\\', '/', trim($path)), '/');
        if ($path === '' || str_contains($path, "\0")) {
            return null;
        }

        $segments = explode('/', $path);
        if (in_array('..', $segments, true)) {
            return null;
        }

        return implode(
            '/',
            array_values(array_filter($segments, static fn(string $segment): bool => $segment !== ''))
        );
    }

    private function getMediaDirectory(): ReadInterface
    {
        return $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);
    }

    private function isContainedMediaPath(ReadInterface $mediaDirectory, string $absolutePath): bool
    {
        $realMediaRoot = $this->file->getRealPath($mediaDirectory->getAbsolutePath());
        $realPath = $this->file->getRealPath($absolutePath);

        return is_string($realMediaRoot)
            && is_string($realPath)
            && str_starts_with($realPath, rtrim($realMediaRoot, '/\\') . DIRECTORY_SEPARATOR);
    }
}
