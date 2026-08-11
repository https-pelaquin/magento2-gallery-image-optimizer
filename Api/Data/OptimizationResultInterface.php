<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Api\Data;

interface OptimizationResultInterface
{
    /**
     * @return string
     */
    public function getProviderCode(): string;

    /**
     * @return string
     */
    public function getContent(): string;

    /**
     * @return string
     */
    public function getMimeType(): string;

    /**
     * @return int
     */
    public function getOriginalSize(): int;

    /**
     * @return int
     */
    public function getOptimizedSize(): int;

    /**
     * @return int|null
     */
    public function getCompressionCount(): ?int;
}
