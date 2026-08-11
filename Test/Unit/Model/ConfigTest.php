<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Test\Unit\Model;

use Pelaquin\GalleryImageOptimizer\Model\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\RemoteStorage\Model\Config as RemoteStorageConfig;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class ConfigTest extends TestCase
{
        public function testRecognizesLocalMediaStorageFromDeploymentConfiguration(): void
        {
                $scopeConfig = $this->createMock(ScopeConfigInterface::class);
                $remoteStorageConfig = $this->createMock(RemoteStorageConfig::class);
                $remoteStorageConfig->expects(self::once())
                        ->method('isEnabled')
                        ->willReturn(false);

                self::assertTrue((new Config($scopeConfig, $remoteStorageConfig))->usesLocalMediaStorage());
        }

        public function testRejectsEnabledRemoteMediaStorage(): void
        {
                $scopeConfig = $this->createMock(ScopeConfigInterface::class);
                $remoteStorageConfig = $this->createMock(RemoteStorageConfig::class);
                $remoteStorageConfig->expects(self::once())
                        ->method('isEnabled')
                        ->willReturn(true);

                self::assertFalse((new Config($scopeConfig, $remoteStorageConfig))->usesLocalMediaStorage());
        }
}
