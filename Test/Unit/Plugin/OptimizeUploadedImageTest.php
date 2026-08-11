<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Test\Unit\Plugin;

use Pelaquin\GalleryImageOptimizer\Api\ImageOptimizationProviderInterface;
use Pelaquin\GalleryImageOptimizer\Api\OptimizationSchedulerInterface;
use Pelaquin\GalleryImageOptimizer\Model\Exception\ImageOptimizerException;
use Pelaquin\GalleryImageOptimizer\Model\Provider\Pool;
use Pelaquin\GalleryImageOptimizer\Plugin\OptimizeUploadedImage;
use Magento\Framework\File\Uploader;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Phrase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[AllowMockObjectsWithoutExpectations]
class OptimizeUploadedImageTest extends TestCase
{
    public function testKeepsUploadResultAndAddsWarningWhenOptimizationFails(): void
    {
        $scheduler = $this->createMock(OptimizationSchedulerInterface::class);
        $provider = $this->createMock(ImageOptimizationProviderInterface::class);
        $messageManager = $this->createMock(ManagerInterface::class);
        $logger = $this->createMock(LoggerInterface::class);

        $provider->method('getCode')->willReturn('tinify');
        $provider->method('getLabel')->willReturn(new Phrase('Tinify'));
        $scheduler->method('schedule')->willThrowException(
            new ImageOptimizerException(
                new Phrase('the provider service is unavailable.'),
                ImageOptimizerException::CATEGORY_UNAVAILABLE,
                'tinify',
                ['http_status' => 500]
            )
        );
        $logger->expects(self::once())
            ->method('error')
            ->with(
                'Image optimization failed.',
                self::callback(static fn(array $context): bool =>
                    $context['http_status'] === 500
                    && $context['provider'] === 'tinify')
            );
        $messageManager->expects(self::once())
            ->method('addWarningMessage')
            ->with(self::callback(static fn(Phrase $message): bool =>
                str_contains((string)$message, 'photo.jpg')
                && str_contains((string)$message, 'Tinify')));

        $plugin = new OptimizeUploadedImage(
            $scheduler,
            new Pool(['tinify' => $provider]),
            $messageManager,
            $logger
        );
        $uploader = $this->createMock(Uploader::class);
        $uploadResult = [
            'path' => '/tmp',
            'file' => 'photo.jpg',
            'size' => 100,
            'type' => 'image/jpeg'
        ];

        $result = $plugin->aroundSave(
            $uploader,
            static fn(): array => $uploadResult,
            '/tmp'
        );

        self::assertSame($uploadResult, $result);
    }

    public function testLoggerFailureDoesNotInvalidateCompletedUpload(): void
    {
        $scheduler = $this->createMock(OptimizationSchedulerInterface::class);
        $provider = $this->createMock(ImageOptimizationProviderInterface::class);
        $messageManager = $this->createMock(ManagerInterface::class);
        $logger = $this->createMock(LoggerInterface::class);
        $provider->method('getCode')->willReturn('tinify');
        $provider->method('getLabel')->willReturn(new Phrase('Tinify'));
        $scheduler->method('schedule')->willThrowException(
            new ImageOptimizerException(
                new Phrase('the provider service is unavailable.'),
                ImageOptimizerException::CATEGORY_UNAVAILABLE,
                'tinify'
            )
        );
        $logger->method('error')->willThrowException(new RuntimeException('Logger failed.'));
        $messageManager->expects(self::once())->method('addWarningMessage');

        $plugin = new OptimizeUploadedImage(
            $scheduler,
            new Pool(['tinify' => $provider]),
            $messageManager,
            $logger
        );
        $uploader = $this->createMock(Uploader::class);
        $uploadResult = [
            'path' => '/tmp',
            'file' => 'photo.jpg',
            'size' => 100,
            'type' => 'image/jpeg'
        ];

        self::assertSame(
            $uploadResult,
            $plugin->aroundSave($uploader, static fn(): array => $uploadResult, '/tmp')
        );
    }
}
