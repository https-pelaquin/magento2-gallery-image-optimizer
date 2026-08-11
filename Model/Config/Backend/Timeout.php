<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Model\Config\Backend;

use Magento\Framework\Exception\LocalizedException;

class Timeout extends \Magento\Framework\App\Config\Value
{
    public function beforeSave(): self
    {
        $value = filter_var($this->getValue(), FILTER_VALIDATE_INT);
        if ($value === false || $value < 1 || $value > 300) {
            throw new LocalizedException(__('The timeout must be an integer between 1 and 300 seconds.'));
        }

        $this->setValue($value);

        return parent::beforeSave();
    }
}
