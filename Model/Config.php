<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\RemoteStorage\Model\Config as RemoteStorageConfig;
use Magento\Store\Model\ScopeInterface;

class Config
{
    public const XML_PATH_PREFIX = 'bp_gallery_image_optimizer';

    private const XML_PATH_ENABLED = self::XML_PATH_PREFIX . '/general/enabled';
    private const XML_PATH_PROVIDER = self::XML_PATH_PREFIX . '/general/provider';
    private const XML_PATH_TIMEOUT = self::XML_PATH_PREFIX . '/general/timeout';
    private const XML_PATH_MAX_INPUT_BYTES = self::XML_PATH_PREFIX . '/limits/max_input_bytes';
    private const XML_PATH_MAX_OUTPUT_BYTES = self::XML_PATH_PREFIX . '/limits/max_output_bytes';
    private const XML_PATH_MAX_PIXELS = self::XML_PATH_PREFIX . '/limits/max_pixels';
    private const XML_PATH_MAX_PENDING_JOBS = self::XML_PATH_PREFIX . '/queue/max_pending_jobs';
    private const XML_PATH_RETENTION_DAYS = self::XML_PATH_PREFIX . '/queue/retention_days';
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ?RemoteStorageConfig $remoteStorageConfig = null
    ) {
    }

    public function isEnabled(?int $storeId): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function getProviderCode(?int $storeId): string
    {
        return trim((string)$this->scopeConfig->getValue(
            self::XML_PATH_PROVIDER,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    public function getTimeout(?int $storeId): int
    {
        $timeout = (int)$this->scopeConfig->getValue(
            self::XML_PATH_TIMEOUT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return max(1, min(300, $timeout));
    }

    public function getMaxInputBytes(?int $storeId): int
    {
        return $this->getPositiveInteger(self::XML_PATH_MAX_INPUT_BYTES, $storeId, 52428800, 1048576, 209715200);
    }

    public function getMaxOutputBytes(?int $storeId): int
    {
        return $this->getPositiveInteger(self::XML_PATH_MAX_OUTPUT_BYTES, $storeId, 62914560, 1048576, 262144000);
    }

    public function getMaxPixels(?int $storeId): int
    {
        return $this->getPositiveInteger(self::XML_PATH_MAX_PIXELS, $storeId, 100000000, 1000000, 200000000);
    }

    public function getMaxPendingJobs(?int $storeId): int
    {
        return $this->getPositiveInteger(self::XML_PATH_MAX_PENDING_JOBS, $storeId, 500, 1, 5000);
    }

    public function getRetentionDays(?int $storeId = null): int
    {
        return $this->getPositiveInteger(self::XML_PATH_RETENTION_DAYS, $storeId, 30, 1, 365);
    }

    public function usesLocalMediaStorage(): bool
    {
        return $this->remoteStorageConfig === null || !$this->remoteStorageConfig->isEnabled();
    }

    private function getPositiveInteger(
        string $path,
        ?int $storeId,
        int $defaultValue,
        int $minimum,
        int $maximum
    ): int {
        $value = (int)$this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $storeId);

        return $value < $minimum || $value > $maximum ? $defaultValue : $value;
    }
}
