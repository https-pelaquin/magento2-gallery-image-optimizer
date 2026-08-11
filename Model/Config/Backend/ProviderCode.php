<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Model\Config\Backend;

use Pelaquin\GalleryImageOptimizer\Model\Provider\Pool;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;

class ProviderCode extends Value
{
        public function __construct(
                Context $context,
                Registry $registry,
                ScopeConfigInterface $config,
                TypeListInterface $cacheTypeList,
                private readonly Pool $providerPool,
                ?\Magento\Framework\Model\ResourceModel\AbstractResource $resource = null,
                ?\Magento\Framework\Data\Collection\AbstractDb $resourceCollection = null,
                array $data = []
        ) {
                parent::__construct(
                        $context,
                        $registry,
                        $config,
                        $cacheTypeList,
                        $resource,
                        $resourceCollection,
                        $data
                );
        }

        public function beforeSave(): self
        {
                $providerCode = trim((string)$this->getValue());
                try {
                        $this->providerPool->get($providerCode);
                } catch (\InvalidArgumentException) {
                        throw new LocalizedException(__('The selected provider is not available.'));
                }

                $this->setValue($providerCode);

                return parent::beforeSave();
        }
}
