<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Api;

interface OptimizationSchedulerInterface
{
    /**
     * Schedules an uploaded image for background optimization.
     *
     * @param string $absolutePath
     * @param int|null $storeId Explicit Store View context when the caller owns the entity scope.
     * @return bool
     */
    public function schedule(string $absolutePath, ?int $storeId = null): bool;
}
