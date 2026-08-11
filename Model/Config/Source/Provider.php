<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Model\Config\Source;

use Pelaquin\GalleryImageOptimizer\Model\Provider\Pool;
use Magento\Framework\Data\OptionSourceInterface;

class Provider implements OptionSourceInterface
{
    public function __construct(
        private readonly Pool $providerPool
    ) {}

    public function toOptionArray(): array
    {
        $options = [];
        foreach ($this->providerPool->getAll() as $provider) {
            $options[] = [
                'value' => $provider->getCode(),
                'label' => $provider->getLabel()
            ];
        }

        return $options;
    }
}
