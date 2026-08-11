<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Model\Job;

class Status
{
    public const PENDING = 'pending';
    public const PROCESSING = 'processing';
    public const PREPARED = 'prepared';
    public const SYNC_PENDING = 'sync_pending';
    public const RETRY = 'retry';
    public const COMPLETED = 'completed';
    public const FAILED = 'failed';
    public const DISCARDED = 'discarded';

    private function __construct()
    {
    }
}
