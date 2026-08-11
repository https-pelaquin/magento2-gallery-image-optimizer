<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Test\Unit\Model\Provider;

use Pelaquin\GalleryImageOptimizer\Api\ImageOptimizationProviderInterface;
use Pelaquin\GalleryImageOptimizer\Model\Provider\Pool;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class PoolTest extends TestCase
{
    public function testReturnsRegisteredProvider(): void
    {
        $provider = $this->createMock(ImageOptimizationProviderInterface::class);
        $provider->method('getCode')->willReturn('example');
        $pool = new Pool(['example' => $provider]);

        self::assertSame($provider, $pool->get('example'));
        self::assertSame(['example' => $provider], $pool->getAll());
    }

    public function testRejectsInvalidProvider(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Pool(['invalid' => new \stdClass()]);
    }

    public function testRejectsUnknownProviderCode(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Pool())->get('missing');
    }
}
