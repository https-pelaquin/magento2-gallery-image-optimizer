<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Pelaquin\GalleryImageOptimizer\Model\Job\Status;

class JobStatus implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => Status::PENDING, 'label' => __('Pending')],
            ['value' => Status::PROCESSING, 'label' => __('Processing')],
            ['value' => Status::PREPARED, 'label' => __('Prepared')],
            ['value' => Status::SYNC_PENDING, 'label' => __('Sync Pending')],
            ['value' => Status::RETRY, 'label' => __('Retry')],
            ['value' => Status::COMPLETED, 'label' => __('Completed')],
            ['value' => Status::FAILED, 'label' => __('Failed')],
            ['value' => Status::DISCARDED, 'label' => __('Discarded')]
        ];
    }
}
