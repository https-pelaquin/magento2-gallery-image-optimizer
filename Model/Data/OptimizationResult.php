<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Model\Data;

use Pelaquin\GalleryImageOptimizer\Api\Data\OptimizationResultInterface;

class OptimizationResult implements OptimizationResultInterface
{
    public function __construct(
        private readonly string $providerCode,
        private readonly string $content,
        private readonly string $mimeType,
        private readonly int $originalSize,
        private readonly int $optimizedSize,
        private readonly ?int $compressionCount = null
    ) {}

    public function getProviderCode(): string
    {
        return $this->providerCode;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function getOriginalSize(): int
    {
        return $this->originalSize;
    }

    public function getOptimizedSize(): int
    {
        return $this->optimizedSize;
    }

    public function getCompressionCount(): ?int
    {
        return $this->compressionCount;
    }
}
