<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Api;

use Pelaquin\GalleryImageOptimizer\Api\Data\OptimizationResultInterface;

interface ImageOptimizerInterface
{
    /**
     * Optimizes an image in place when the module is enabled.
     *
     * @param string $absolutePath
     * @param int|null $storeId
     * @param string|null $providerCode
     * @param string|null $expectedContentHash
     * @return OptimizationResultInterface|null
     */
    public function optimize(
        string $absolutePath,
        ?int $storeId = null,
        ?string $providerCode = null,
        ?string $expectedContentHash = null
    ): ?OptimizationResultInterface;
}
