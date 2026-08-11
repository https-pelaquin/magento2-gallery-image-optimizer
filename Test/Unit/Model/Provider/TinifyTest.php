<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Test\Unit\Model\Provider;

use Pelaquin\GalleryImageOptimizer\Model\Exception\ImageOptimizerException;
use Pelaquin\GalleryImageOptimizer\Model\Provider\Tinify;
use Pelaquin\GalleryImageOptimizer\Model\Provider\Tinify\Config;
use Pelaquin\GalleryImageOptimizer\Model\Config as ModuleConfig;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\HTTP\Client\CurlFactory;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class TinifyTest extends TestCase
{
    private CurlFactory&MockObject $curlFactory;
    private Config&MockObject $config;
    private ModuleConfig&MockObject $moduleConfig;
    private Tinify $provider;

    protected function setUp(): void
    {
        $this->curlFactory = $this->createMock(CurlFactory::class);
        $this->config = $this->createMock(Config::class);
        $this->moduleConfig = $this->createMock(ModuleConfig::class);
        $this->config->method('getApiKey')->with(null)->willReturn('secret-key');
        $this->moduleConfig->method('getMaxOutputBytes')->with(null)->willReturn(62914560);

        $this->provider = new Tinify(
            $this->curlFactory,
            $this->config,
            $this->moduleConfig
        );
    }

    public function testReportsSupportedMimeTypes(): void
    {
        self::assertTrue($this->provider->supports('image/jpeg'));
        self::assertTrue($this->provider->supports('image/png'));
        self::assertTrue($this->provider->supports('image/webp'));
        self::assertTrue($this->provider->supports('image/avif'));
        self::assertFalse($this->provider->supports('image/gif'));
    }

    public function testUploadsAndDownloadsOptimizedImage(): void
    {
        $uploadClient = $this->createMock(Curl::class);
        $downloadClient = $this->createMock(Curl::class);
        $this->curlFactory->expects(self::exactly(2))
            ->method('create')
            ->willReturnOnConsecutiveCalls($uploadClient, $downloadClient);

        $uploadClient->expects(self::once())
            ->method('post')
            ->with('https://api.tinify.com/shrink', 'original');
        $uploadClient->method('getStatus')->willReturn(201);
        $uploadClient->method('getHeaders')->willReturn([
            'Location' => 'https://api.tinify.com/output/abc123',
            'Compression-Count' => '21'
        ]);
        $uploadHeaders = [];
        $uploadClient->method('addHeader')->willReturnCallback(
            static function (string $name, string $value) use (&$uploadHeaders): void {
                $uploadHeaders[$name] = $value;
            }
        );

        $downloadClient->method('getStatus')->willReturn(200);
        $downloadClient->method('getHeaders')->willReturn([
            'Content-Type' => 'image/jpeg',
            'Compression-Count' => '22'
        ]);
        $downloadOptions = [];
        $downloadClient->method('setOption')->willReturnCallback(
            static function ($option, $value) use (&$downloadOptions): void {
                $downloadOptions[$option] = $value;
            }
        );
        $downloadClient->expects(self::once())
            ->method('get')
            ->with('https://api.tinify.com/output/abc123')
            ->willReturnCallback(static function () use (&$downloadOptions): void {
                $downloadOptions[CURLOPT_WRITEFUNCTION](null, 'small');
            });

        $result = $this->provider->optimize('original', 'image/jpeg', 10);

        self::assertSame('tinify', $result->getProviderCode());
        self::assertSame('small', $result->getContent());
        self::assertSame('image/jpeg', $result->getMimeType());
        self::assertSame(22, $result->getCompressionCount());
        self::assertArrayHasKey('Expect', $uploadHeaders);
        self::assertSame('', $uploadHeaders['Expect']);
    }

    public function testMapsUnauthorizedResponseToAuthenticationFailure(): void
    {
        $uploadClient = $this->createMock(Curl::class);
        $this->curlFactory->method('create')->willReturn($uploadClient);
        $configuredOptions = [];
        $uploadClient->method('setOption')->willReturnCallback(
            static function ($option, $value) use (&$configuredOptions): void {
                $configuredOptions[$option] = $value;
            }
        );
        $uploadClient->method('getStatus')->willReturn(401);
        $uploadClient->method('getBody')->willReturn(
            '{"error":"Unauthorized","message":"Credentials are invalid"}'
        );

        try {
            $this->provider->optimize('original', 'image/jpeg', 10);
            self::fail('An unauthorized response must raise an exception.');
        } catch (ImageOptimizerException $exception) {
            self::assertSame(ImageOptimizerException::CATEGORY_AUTHENTICATION, $exception->getCategory());
            self::assertSame(401, $exception->getLogContext()['http_status']);
            self::assertSame('Credentials are invalid', $exception->getLogContext()['api_message']);
            self::assertSame(CURL_HTTP_VERSION_1_1, $configuredOptions[CURLOPT_HTTP_VERSION]);
            self::assertArrayHasKey('elapsed_ms', $exception->getLogContext());
        }
    }

    public function testRejectsOutputUrlFromAnotherHost(): void
    {
        $uploadClient = $this->createMock(Curl::class);
        $this->curlFactory->method('create')->willReturn($uploadClient);
        $uploadClient->method('getStatus')->willReturn(201);
        $uploadClient->method('getHeaders')->willReturn([
            'Location' => 'https://example.com/output/abc123'
        ]);

        $this->expectException(ImageOptimizerException::class);

        $this->provider->optimize('original', 'image/jpeg', 10);
    }

    public function testTreatsInterimHttpStatusAsTemporaryFailure(): void
    {
        $uploadClient = $this->createMock(Curl::class);
        $this->curlFactory->method('create')->willReturn($uploadClient);
        $uploadClient->method('getStatus')->willReturn(100);
        $uploadClient->method('getBody')->willReturn('');

        try {
            $this->provider->optimize('original', 'image/jpeg', 10);
            self::fail('An interim HTTP status must not be accepted as the final provider response.');
        } catch (ImageOptimizerException $exception) {
            self::assertSame(ImageOptimizerException::CATEGORY_UNAVAILABLE, $exception->getCategory());
            self::assertSame(100, $exception->getLogContext()['http_status']);
        }
    }
}
