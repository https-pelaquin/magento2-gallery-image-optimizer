<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Model\Data;

class MediaEnqueueResult
{
        public function __construct(
                private readonly int $visitedFiles,
                private readonly int $eligibleImages,
                private readonly int $queuedImages,
                private readonly int $knownImages,
                private readonly int $rejectedImages,
                private readonly int $failedImages,
                private readonly bool $queueFull,
                private readonly array $messages
        ) {
        }

        public function getVisitedFiles(): int
        {
                return $this->visitedFiles;
        }

        public function getEligibleImages(): int
        {
                return $this->eligibleImages;
        }

        public function getQueuedImages(): int
        {
                return $this->queuedImages;
        }

        public function getKnownImages(): int
        {
                return $this->knownImages;
        }

        public function getRejectedImages(): int
        {
                return $this->rejectedImages;
        }

        public function getFailedImages(): int
        {
                return $this->failedImages;
        }

        public function isQueueFull(): bool
        {
                return $this->queueFull;
        }

        public function getMessages(): array
        {
                return $this->messages;
        }
}
