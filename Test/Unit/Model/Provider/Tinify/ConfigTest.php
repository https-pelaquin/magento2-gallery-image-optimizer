<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Test\Unit\Model\Provider\Tinify;

use Pelaquin\GalleryImageOptimizer\Model\Provider\Tinify\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class ConfigTest extends TestCase
{
    public function testReturnsDecryptedApiKey(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $encryptor = $this->createMock(EncryptorInterface::class);
        $scopeConfig->expects(self::once())
            ->method('getValue')
            ->with(
                'bp_gallery_image_optimizer/providers/tinify/api_key',
                ScopeInterface::SCOPE_STORE,
                4
            )
            ->willReturn('0:3:encrypted-value');
        $encryptor->expects(self::once())
            ->method('decrypt')
            ->with('0:3:encrypted-value')
            ->willReturn('plain-api-key');

        self::assertSame('plain-api-key', (new Config($scopeConfig, $encryptor))->getApiKey(4));
    }

    public function testDoesNotDecryptEmptyConfiguration(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $encryptor = $this->createMock(EncryptorInterface::class);
        $scopeConfig->method('getValue')->willReturn('');
        $encryptor->expects(self::never())->method('decrypt');

        self::assertSame('', (new Config($scopeConfig, $encryptor))->getApiKey(null));
    }

    public function testReturnsConfiguredMonthlyCompressionLimit(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $encryptor = $this->createMock(EncryptorInterface::class);
        $scopeConfig->expects(self::once())
            ->method('getValue')
            ->with(
                'bp_gallery_image_optimizer/providers/tinify/monthly_limit',
                ScopeInterface::SCOPE_STORE,
                2
            )
            ->willReturn('750');

        self::assertSame(750, (new Config($scopeConfig, $encryptor))->getMonthlyCompressionLimit(2));
    }

    public function testNormalizesInvalidMonthlyCompressionLimitToZero(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $encryptor = $this->createMock(EncryptorInterface::class);
        $scopeConfig->method('getValue')->willReturn('-10');

        self::assertSame(0, (new Config($scopeConfig, $encryptor))->getMonthlyCompressionLimit(null));
    }
}
