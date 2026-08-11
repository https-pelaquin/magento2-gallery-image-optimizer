<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Model\Provider;

use Pelaquin\GalleryImageOptimizer\Api\ImageOptimizationProviderInterface;
use InvalidArgumentException;

class Pool
{
    /**
     * @var ImageOptimizationProviderInterface[]
     */
    private array $providers = [];

    public function __construct(array $providers = [])
    {
        foreach ($providers as $code => $provider) {
            if (!$provider instanceof ImageOptimizationProviderInterface) {
                throw new InvalidArgumentException(
                    sprintf('Image optimization provider "%s" must implement the provider interface.', $code)
                );
            }

            $providerCode = (string)$provider->getCode();
            if ($providerCode === ''
                || !preg_match('/^[a-z0-9_]+$/', $providerCode)
                || (string)$code !== $providerCode
            ) {
                throw new InvalidArgumentException(
                    sprintf('Image optimization provider "%s" must use the same valid DI and provider code.', $code)
                );
            }

            $this->providers[(string)$code] = $provider;
        }
    }

    public function get(string $code): ImageOptimizationProviderInterface
    {
        if (!isset($this->providers[$code])) {
            throw new InvalidArgumentException(sprintf('Image optimization provider "%s" is not registered.', $code));
        }

        return $this->providers[$code];
    }

    /**
     * @return ImageOptimizationProviderInterface[]
     */
    public function getAll(): array
    {
        return $this->providers;
    }
}
