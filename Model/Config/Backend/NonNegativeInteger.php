<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Model\Config\Backend;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class NonNegativeInteger extends Value
{
        public function beforeSave(): self
        {
                $value = filter_var($this->getValue(), FILTER_VALIDATE_INT);
                if ($value === false || $value < 0) {
                        throw new LocalizedException(__('The value must be zero or a positive integer.'));
                }

                $this->setValue($value);

                return parent::beforeSave();
        }
}
