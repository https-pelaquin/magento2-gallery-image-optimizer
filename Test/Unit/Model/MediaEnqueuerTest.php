<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Test\Unit\Model;

use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadInterface;
use Magento\Framework\Filesystem\Driver\File;
use Pelaquin\GalleryImageOptimizer\Model\Config;
use Pelaquin\GalleryImageOptimizer\Model\MediaEnqueuer;
use Pelaquin\GalleryImageOptimizer\Model\OptimizationScheduler;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class MediaEnqueuerTest extends TestCase
{
        public function testScansSupportedImagesAndSkipsGeneratedDirectories(): void
        {
                $mediaRoot = sys_get_temp_dir() . '/bp_media_' . bin2hex(random_bytes(6));
                mkdir($mediaRoot . '/cache', 0777, true);
                mkdir($mediaRoot . '/nested', 0777, true);
                file_put_contents($mediaRoot . '/photo.jpg', 'jpeg');
                file_put_contents($mediaRoot . '/cache/generated.jpg', 'generated');
                file_put_contents($mediaRoot . '/nested/photo.png', 'png');
                file_put_contents($mediaRoot . '/nested/readme.txt', 'text');

                try {
                        $scheduler = $this->createMock(OptimizationScheduler::class);
                        $config = $this->createMock(Config::class);
                        $filesystem = $this->createMock(Filesystem::class);
                        $mediaDirectory = $this->createMock(ReadInterface::class);
                        $logger = $this->createMock(LoggerInterface::class);
                        $config->method('isEnabled')->with(null)->willReturn(true);
                        $config->method('usesLocalMediaStorage')->willReturn(true);
                        $filesystem->method('getDirectoryRead')->willReturn($mediaDirectory);
                        $mediaDirectory->method('getAbsolutePath')
                                ->willReturnCallback(
                                        static fn (?string $path = null): string => $path === null || $path === ''
                                                ? $mediaRoot
                                                : $mediaRoot . '/' . $path
                                );
                        $scheduler->expects(self::exactly(2))
                                ->method('schedule')
                                ->willReturnOnConsecutiveCalls(true, false);

                        $result = (new MediaEnqueuer(
                                $scheduler,
                                $config,
                                $filesystem,
                                new File(),
                                $logger
                        ))->enqueue();

                        self::assertSame(3, $result->getVisitedFiles());
                        self::assertSame(2, $result->getEligibleImages());
                        self::assertSame(1, $result->getQueuedImages());
                        self::assertSame(1, $result->getKnownImages());
                        self::assertSame(0, $result->getRejectedImages());
                        self::assertSame(0, $result->getFailedImages());
                        self::assertFalse($result->isQueueFull());
                } finally {
                        $this->removeDirectory($mediaRoot);
                }
        }

        private function removeDirectory(string $directory): void
        {
                if (!is_dir($directory)) {
                        return;
                }

                foreach (scandir($directory) ?: [] as $name) {
                        if ($name === '.' || $name === '..') {
                                continue;
                        }

                        $path = $directory . '/' . $name;
                        if (is_dir($path)) {
                                $this->removeDirectory($path);
                        } else {
                                unlink($path);
                        }
                }
                rmdir($directory);
        }
}
