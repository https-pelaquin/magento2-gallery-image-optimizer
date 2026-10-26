<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Test\Unit\Model\Config\Source;

use Pelaquin\GalleryImageOptimizer\Model\Config\Source\JobStatus;
use Pelaquin\GalleryImageOptimizer\Model\Job\Status;
use PHPUnit\Framework\TestCase;

class JobStatusTest extends TestCase
{
    public function testOffersEveryJobStatusWithLabel(): void
    {
        $options = (new JobStatus())->toOptionArray();

        self::assertSame(
            [
                Status::PENDING,
                Status::PROCESSING,
                Status::PREPARED,
                Status::SYNC_PENDING,
                Status::RETRY,
                Status::COMPLETED,
                Status::FAILED,
                Status::DISCARDED
            ],
            array_column($options, 'value')
        );
        foreach ($options as $option) {
            self::assertNotSame('', (string)$option['label']);
        }
    }
}
