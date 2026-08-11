<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Model\Provider\Tinify;

use Pelaquin\GalleryImageOptimizer\Model\Config as ModuleConfig;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;

class Config
{
    private const XML_PATH_API_KEY = ModuleConfig::XML_PATH_PREFIX . '/providers/tinify/api_key';
    private const XML_PATH_MONTHLY_LIMIT = ModuleConfig::XML_PATH_PREFIX . '/providers/tinify/monthly_limit';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    public function getApiKey(?int $storeId): string
    {
        $encryptedApiKey = trim((string)$this->scopeConfig->getValue(
            self::XML_PATH_API_KEY,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));

        return $encryptedApiKey === ''
            ? ''
            : trim($this->encryptor->decrypt($encryptedApiKey));
    }

    public function getMonthlyCompressionLimit(?int $storeId): int
    {
        $limit = (int)$this->scopeConfig->getValue(
            self::XML_PATH_MONTHLY_LIMIT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return max(0, min(10000000, $limit));
    }
}
