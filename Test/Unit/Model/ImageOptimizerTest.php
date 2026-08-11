<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Test\Unit\Model;

use Pelaquin\GalleryImageOptimizer\Api\ImageOptimizationProviderInterface;
use Pelaquin\GalleryImageOptimizer\Model\Config;
use Pelaquin\GalleryImageOptimizer\Model\Data\OptimizationResult;
use Pelaquin\GalleryImageOptimizer\Model\Exception\ImageOptimizerException;
use Pelaquin\GalleryImageOptimizer\Model\ImageOptimizer;
use Pelaquin\GalleryImageOptimizer\Model\Provider\Pool;
use Magento\Framework\File\Mime;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Image\Adapter\AbstractAdapter;
use Magento\Framework\Image\AdapterFactory;
use Magento\Framework\Phrase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class ImageOptimizerTest extends TestCase
{
    private Config&MockObject $config;
    private ImageOptimizationProviderInterface&MockObject $provider;
    private File&MockObject $file;
    private Mime&MockObject $mime;
    private AdapterFactory&MockObject $adapterFactory;
    private ImageOptimizer $imageOptimizer;

    protected function setUp(): void
    {
        $this->config = $this->createMock(Config::class);
        $this->provider = $this->createMock(ImageOptimizationProviderInterface::class);
        $this->file = $this->createMock(File::class);
        $this->mime = $this->createMock(Mime::class);
        $this->adapterFactory = $this->createMock(AdapterFactory::class);

        $this->provider->method('getCode')->willReturn('example');

        $this->imageOptimizer = new ImageOptimizer(
            $this->config,
            new Pool(['example' => $this->provider]),
            $this->file,
            $this->mime,
            $this->adapterFactory
        );
    }

    public function testReturnsNullWhenModuleIsDisabled(): void
    {
        $this->config->expects(self::once())->method('isEnabled')->with(null)->willReturn(false);
        $this->mime->expects(self::never())->method('getMimeType');

        self::assertNull($this->imageOptimizer->optimize('/tmp/photo.jpg'));
    }

    public function testReturnsNullForNonImageFile(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->mime->method('getMimeType')->willReturn('application/pdf');
        $this->provider->expects(self::never())->method('optimize');

        self::assertNull($this->imageOptimizer->optimize('/tmp/document.pdf'));
    }

    public function testRejectsUnsupportedImageWithoutChangingFile(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->config->method('getProviderCode')->willReturn('example');
        $this->mime->method('getMimeType')->willReturn('image/gif');
        $this->provider->method('supports')->with('image/gif')->willReturn(false);
        $this->file->expects(self::never())->method('fileGetContents');
        $this->file->expects(self::never())->method('rename');

        try {
            $this->imageOptimizer->optimize('/tmp/animation.gif');
            self::fail('An unsupported image must raise an exception.');
        } catch (ImageOptimizerException $exception) {
            self::assertSame(ImageOptimizerException::CATEGORY_UNSUPPORTED, $exception->getCategory());
        }
    }

    public function testProviderFailureDoesNotWriteOrRenameOriginalFile(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->config->method('getProviderCode')->willReturn('example');
        $this->config->method('getTimeout')->willReturn(10);
        $this->config->method('getMaxInputBytes')->willReturn(52428800);
        $this->mime->method('getMimeType')->willReturn('image/jpeg');
        $this->provider->method('supports')->willReturn(true);
        $this->provider->method('optimize')->willThrowException(
            new ImageOptimizerException(
                new Phrase('the provider service is unavailable.'),
                ImageOptimizerException::CATEGORY_UNAVAILABLE,
                'example'
            )
        );
        $this->file->method('fileGetContents')->willReturn('original-image');
        $this->file->method('stat')->willReturn(['size' => 14]);
        $this->file->expects(self::never())->method('filePutContents');
        $this->file->expects(self::never())->method('rename');

        $adapter = $this->createMock(AbstractAdapter::class);
        $adapter->method('getOriginalWidth')->willReturn(800);
        $adapter->method('getOriginalHeight')->willReturn(600);
        $this->adapterFactory->method('create')->willReturn($adapter);

        $this->expectException(ImageOptimizerException::class);

        $this->imageOptimizer->optimize('/tmp/photo.jpg');
    }

    public function testOptimizesAndAtomicallyReplacesImage(): void
    {
        $path = '/tmp/photo.jpg';
        $originalContent = 'original-image';
        $optimizedContent = 'optimized';
        $result = new OptimizationResult(
            'example',
            $optimizedContent,
            'image/jpeg',
            strlen($originalContent),
            strlen($optimizedContent),
            12
        );

        $this->config->method('isEnabled')->willReturn(true);
        $this->config->method('getProviderCode')->willReturn('example');
        $this->config->method('getTimeout')->willReturn(10);
        $this->config->method('getMaxInputBytes')->willReturn(52428800);
        $this->config->method('getMaxOutputBytes')->willReturn(62914560);
        $this->mime->expects(self::exactly(2))->method('getMimeType')->willReturn('image/jpeg');
        $this->provider->method('supports')->with('image/jpeg')->willReturn(true);
        $this->provider->expects(self::once())
            ->method('optimize')
            ->with($originalContent, 'image/jpeg', 10, null)
            ->willReturn($result);
        $this->file->expects(self::once())
            ->method('fileGetContents')
            ->with($path)
            ->willReturn($originalContent);
        $this->file->method('stat')->with($path)->willReturn(['size' => strlen($originalContent)]);
        $this->file->expects(self::once())
            ->method('filePutContents')
            ->with(
                self::callback(static fn(string $temporaryPath): bool =>
                    str_contains($temporaryPath, '.image-optimizer-')),
                $optimizedContent
            );
        $this->file->expects(self::once())
            ->method('rename')
            ->with(
                self::callback(static fn(string $temporaryPath): bool =>
                    str_contains($temporaryPath, '.image-optimizer-')),
                $path
            )
            ->willReturn(true);
        $this->file->method('isExists')->willReturn(false);

        $originalAdapter = $this->createMock(AbstractAdapter::class);
        $originalAdapter->expects(self::once())->method('open')->with($path);
        $originalAdapter->method('getOriginalWidth')->willReturn(800);
        $originalAdapter->method('getOriginalHeight')->willReturn(600);

        $optimizedAdapter = $this->createMock(AbstractAdapter::class);
        $optimizedAdapter->expects(self::once())
            ->method('open')
            ->with(self::callback(static fn(string $temporaryPath): bool =>
                str_contains($temporaryPath, '.image-optimizer-')));
        $optimizedAdapter->method('getOriginalWidth')->willReturn(800);
        $optimizedAdapter->method('getOriginalHeight')->willReturn(600);

        $this->adapterFactory->expects(self::exactly(2))
            ->method('create')
            ->willReturnOnConsecutiveCalls($originalAdapter, $optimizedAdapter);

        self::assertSame($result, $this->imageOptimizer->optimize($path));
    }

    public function testRejectsImageLargerThanConfiguredLimitBeforeReadingIt(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->config->method('getProviderCode')->willReturn('example');
        $this->config->method('getMaxInputBytes')->willReturn(10);
        $this->mime->method('getMimeType')->willReturn('image/jpeg');
        $this->provider->method('supports')->willReturn(true);
        $this->file->method('stat')->willReturn(['size' => 11]);
        $this->file->expects(self::never())->method('fileGetContents');

        try {
            $this->imageOptimizer->optimize('/tmp/photo.jpg');
            self::fail('An oversized image must be rejected before it is loaded into memory.');
        } catch (ImageOptimizerException $exception) {
            self::assertSame(ImageOptimizerException::CATEGORY_LIMIT, $exception->getCategory());
        }
    }
}
