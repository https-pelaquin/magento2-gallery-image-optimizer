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
use Magento\Framework\Phrase;

interface ImageOptimizationProviderInterface
{
    /**
     * Returns the provider identifier used in configuration.
     *
     * @return string
     */
    public function getCode(): string;

    /**
     * Returns the provider label displayed in the Admin.
     *
     * @return Phrase
     */
    public function getLabel(): Phrase;

    /**
     * Checks whether the provider supports the image MIME type.
     *
     * @param string $mimeType
     * @return bool
     */
    public function supports(string $mimeType): bool;

    /**
     * Optimizes image content without changing its format or dimensions.
     *
     * @param string $content
     * @param string $mimeType
     * @param int $timeoutSeconds
     * @param int|null $storeId
     * @return OptimizationResultInterface
     */
    public function optimize(
        string $content,
        string $mimeType,
        int $timeoutSeconds,
        ?int $storeId = null
    ): OptimizationResultInterface;
}
