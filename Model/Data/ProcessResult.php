<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Model\Data;

class ProcessResult
{
        public function __construct(
                private readonly bool $lockAcquired,
                private readonly int $processedJobs,
                private readonly int $purgedJobs,
                private readonly bool $hasFailed
        ) {
        }

        public function isLockAcquired(): bool
        {
                return $this->lockAcquired;
        }

        public function getProcessedJobs(): int
        {
                return $this->processedJobs;
        }

        public function getPurgedJobs(): int
        {
                return $this->purgedJobs;
        }

        public function hasFailed(): bool
        {
                return $this->hasFailed;
        }
}
