<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Model\Provider;

use Exception;
use Pelaquin\GalleryImageOptimizer\Api\Data\OptimizationResultInterface;
use Pelaquin\GalleryImageOptimizer\Api\ImageOptimizationProviderInterface;
use Pelaquin\GalleryImageOptimizer\Model\Data\OptimizationResult;
use Pelaquin\GalleryImageOptimizer\Model\Exception\ImageOptimizerException;
use Pelaquin\GalleryImageOptimizer\Model\Config as ModuleConfig;
use Pelaquin\GalleryImageOptimizer\Model\Provider\Tinify\Config as TinifyConfig;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\HTTP\Client\CurlFactory;
use Magento\Framework\Phrase;

class Tinify implements ImageOptimizationProviderInterface
{
    public const CODE = 'tinify';

    private const SHRINK_URL = 'https://api.tinify.com/shrink';
    private const API_HOST = 'api.tinify.com';
    private const CONNECT_TIMEOUT_MILLISECONDS = 3000;
    private const SUPPORTED_MIME_TYPES = [
        'image/avif',
        'image/webp',
        'image/jpeg',
        'image/png'
    ];

    public function __construct(
        private readonly CurlFactory $curlFactory,
        private readonly TinifyConfig $config,
        private readonly ModuleConfig $moduleConfig
    ) {
    }

    public function getCode(): string
    {
        return self::CODE;
    }

    public function getLabel(): Phrase
    {
        return __('Tinify');
    }

    public function supports(string $mimeType): bool
    {
        return in_array($this->normalizeMimeType($mimeType), self::SUPPORTED_MIME_TYPES, true);
    }

    public function optimize(
        string $content,
        string $mimeType,
        int $timeoutSeconds,
        ?int $storeId = null
    ): OptimizationResultInterface {
        $apiKey = $this->config->getApiKey($storeId);
        if ($apiKey === '') {
            throw new ImageOptimizerException(
                __('the provider API key is not configured.'),
                ImageOptimizerException::CATEGORY_CONFIGURATION,
                self::CODE,
                ['stage' => 'configuration']
            );
        }

        // O mesmo prazo é compartilhado pelas duas chamadas para limitar o tempo total do upload.
        $deadline = microtime(true) + $timeoutSeconds;
        $uploadClient = $this->createClient($apiKey, $this->getRemainingMilliseconds($deadline));
        $uploadClient->addHeader('Content-Type', 'application/octet-stream');
        $uploadClient->addHeader('Accept', 'application/json');
        // Evita que o parser de headers do Magento retenha o status intermediário HTTP 100.
        $uploadClient->addHeader('Expect', '');
        $uploadStartedAt = microtime(true);

        try {
            $uploadClient->post(self::SHRINK_URL, $content);
        } catch (Exception $exception) {
            throw $this->createTransportException(
                'upload',
                $exception,
                $this->getElapsedMilliseconds($uploadStartedAt)
            );
        }

        $uploadElapsedMilliseconds = $this->getElapsedMilliseconds($uploadStartedAt);
        if ($uploadClient->getStatus() !== 201) {
            throw $this->createResponseException(
                $uploadClient,
                'upload',
                $uploadElapsedMilliseconds
            );
        }

        $location = $this->getHeader($uploadClient, 'Location');
        if ($location === null || !$this->isValidOutputUrl($location)) {
            throw new ImageOptimizerException(
                __('the provider returned an invalid response.'),
                ImageOptimizerException::CATEGORY_INVALID_RESPONSE,
                self::CODE,
                [
                    'stage' => 'upload',
                    'http_status' => $uploadClient->getStatus(),
                    'elapsed_ms' => $uploadElapsedMilliseconds,
                    'reason' => 'invalid_location'
                ]
            );
        }

        $downloadClient = $this->createClient($apiKey, $this->getRemainingMilliseconds($deadline));
        $downloadClient->addHeader('Accept', 'image/*');
        $downloadStartedAt = microtime(true);
        $maximumOutputBytes = $this->moduleConfig->getMaxOutputBytes($storeId);
        $temporaryFile = tmpfile();
        if ($temporaryFile === false) {
            throw new ImageOptimizerException(
                __('the optimized image could not be saved.'),
                ImageOptimizerException::CATEGORY_FILE,
                self::CODE,
                ['stage' => 'download_temporary_file']
            );
        }

        $downloadedBytes = 0;
        $sizeLimitExceeded = false;
        $downloadClient->setOption(
            CURLOPT_WRITEFUNCTION,
            static function ($handle, string $chunk) use (
                $temporaryFile,
                $maximumOutputBytes,
                &$downloadedBytes,
                &$sizeLimitExceeded
            ): int {
                $downloadedBytes += strlen($chunk);
                if ($downloadedBytes > $maximumOutputBytes) {
                    $sizeLimitExceeded = true;

                    return 0;
                }

                return fwrite($temporaryFile, $chunk) ?: 0;
            }
        );

        try {
            $downloadClient->get($location);
        } catch (Exception $exception) {
            if ($sizeLimitExceeded) {
                throw new ImageOptimizerException(
                    __('the provider returned an image that exceeds the configured safety limit.'),
                    ImageOptimizerException::CATEGORY_LIMIT,
                    self::CODE,
                    ['stage' => 'download_size_validation', 'maximum_bytes' => $maximumOutputBytes],
                    $exception
                );
            }

            throw $this->createTransportException(
                'download',
                $exception,
                $this->getElapsedMilliseconds($downloadStartedAt)
            );
        }

        try {
            $downloadElapsedMilliseconds = $this->getElapsedMilliseconds($downloadStartedAt);
            if ($sizeLimitExceeded) {
                throw new ImageOptimizerException(
                    __('the provider returned an image that exceeds the configured safety limit.'),
                    ImageOptimizerException::CATEGORY_LIMIT,
                    self::CODE,
                    ['stage' => 'download_size_validation', 'maximum_bytes' => $maximumOutputBytes]
                );
            }

            if ($downloadClient->getStatus() !== 200) {
                throw $this->createResponseException(
                    $downloadClient,
                    'download',
                    $downloadElapsedMilliseconds
                );
            }

            $contentLength = $this->getHeader($downloadClient, 'Content-Length');
            if (is_numeric($contentLength) && (int)$contentLength > $maximumOutputBytes) {
                throw new ImageOptimizerException(
                    __('the provider returned an image that exceeds the configured safety limit.'),
                    ImageOptimizerException::CATEGORY_LIMIT,
                    self::CODE,
                    ['stage' => 'download_content_length', 'maximum_bytes' => $maximumOutputBytes]
                );
            }

            rewind($temporaryFile);
            $optimizedContent = stream_get_contents($temporaryFile);
            $outputMimeType = $this->normalizeMimeType((string)$this->getHeader($downloadClient, 'Content-Type'));
            if (!is_string($optimizedContent)
                || $optimizedContent === ''
                || !in_array($outputMimeType, self::SUPPORTED_MIME_TYPES, true)
            ) {
                throw new ImageOptimizerException(
                    __('the provider returned an invalid image.'),
                    ImageOptimizerException::CATEGORY_INVALID_RESPONSE,
                    self::CODE,
                    [
                        'stage' => 'download',
                        'http_status' => $downloadClient->getStatus(),
                        'elapsed_ms' => $downloadElapsedMilliseconds,
                        'content_type' => $outputMimeType,
                        'reason' => !is_string($optimizedContent) || $optimizedContent === ''
                            ? 'empty_body'
                            : 'invalid_content_type'
                    ]
                );
            }

            $compressionCount = $this->getHeader($downloadClient, 'Compression-Count')
                ?? $this->getHeader($uploadClient, 'Compression-Count');

            return new OptimizationResult(
                self::CODE,
                $optimizedContent,
                $outputMimeType,
                strlen($content),
                strlen($optimizedContent),
                is_numeric($compressionCount) ? (int)$compressionCount : null
            );
        } finally {
            fclose($temporaryFile);
        }
    }

    private function createClient(string $apiKey, int $timeoutMilliseconds): Curl
    {
        $client = $this->curlFactory->create();
        $client->setTimeout(0);
        $client->setCredentials('api', $apiKey);
        $client->setOption(CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
        $client->setOption(CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);
        $client->setOption(CURLOPT_FOLLOWLOCATION, false);
        $client->setOption(CURLOPT_SSL_VERIFYPEER, true);
        $client->setOption(CURLOPT_SSL_VERIFYHOST, 2);
        $client->setOption(CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        $client->setOption(CURLOPT_TIMEOUT_MS, $timeoutMilliseconds);
        $client->setOption(
            CURLOPT_CONNECTTIMEOUT_MS,
            min(self::CONNECT_TIMEOUT_MILLISECONDS, $timeoutMilliseconds)
        );

        return $client;
    }

    private function getRemainingMilliseconds(float $deadline): int
    {
        $remainingMilliseconds = (int)floor(($deadline - microtime(true)) * 1000);
        if ($remainingMilliseconds < 1) {
            throw new ImageOptimizerException(
                __('the provider request timed out.'),
                ImageOptimizerException::CATEGORY_UNAVAILABLE,
                self::CODE,
                ['stage' => 'timeout']
            );
        }

        return $remainingMilliseconds;
    }

    private function getElapsedMilliseconds(float $startedAt): int
    {
        return (int)round((microtime(true) - $startedAt) * 1000);
    }

    private function getHeader(Curl $client, string $headerName): ?string
    {
        foreach ($client->getHeaders() as $name => $value) {
            if (strcasecmp((string)$name, $headerName) === 0) {
                return is_array($value) ? (string)end($value) : (string)$value;
            }
        }

        return null;
    }

    private function isValidOutputUrl(string $location): bool
    {
        $parts = parse_url($location);

        return is_array($parts)
            && strtolower((string)($parts['scheme'] ?? '')) === 'https'
            && strtolower((string)($parts['host'] ?? '')) === self::API_HOST
            && (!isset($parts['port']) || (int)$parts['port'] === 443)
            && !isset($parts['user'])
            && !isset($parts['pass'])
            && !isset($parts['fragment'])
            && str_starts_with((string)($parts['path'] ?? ''), '/output/');
    }

    private function createTransportException(
        string $stage,
        Exception $exception,
        int $elapsedMilliseconds
    ): ImageOptimizerException
    {
        return new ImageOptimizerException(
            __('the provider service is unavailable.'),
            ImageOptimizerException::CATEGORY_UNAVAILABLE,
            self::CODE,
            [
                'stage' => $stage,
                'elapsed_ms' => $elapsedMilliseconds,
                'transport_error' => $exception->getMessage()
            ],
            $exception
        );
    }

    private function createResponseException(
        Curl $client,
        string $stage,
        int $elapsedMilliseconds
    ): ImageOptimizerException
    {
        $status = $client->getStatus();
        $response = json_decode((string)$client->getBody(), true);
        $context = [
            'stage' => $stage,
            'elapsed_ms' => $elapsedMilliseconds,
            'http_status' => $status,
            'api_error' => is_array($response) ? ($response['error'] ?? null) : null,
            'api_message' => is_array($response) ? ($response['message'] ?? null) : null
        ];

        if ($status === 401 || $status === 403) {
            return new ImageOptimizerException(
                __('authentication with the provider failed.'),
                ImageOptimizerException::CATEGORY_AUTHENTICATION,
                self::CODE,
                $context
            );
        }

        if ($status === 429) {
            return new ImageOptimizerException(
                __('the provider request limit was reached.'),
                ImageOptimizerException::CATEGORY_RATE_LIMIT,
                self::CODE,
                $context
            );
        }

        if ($status >= 100 && $status < 200) {
            return new ImageOptimizerException(
                __('the provider service is unavailable.'),
                ImageOptimizerException::CATEGORY_UNAVAILABLE,
                self::CODE,
                $context
            );
        }

        if ($status >= 400 && $status < 500) {
            return new ImageOptimizerException(
                __('the provider rejected the image.'),
                ImageOptimizerException::CATEGORY_REJECTED,
                self::CODE,
                $context
            );
        }

        if ($status >= 500) {
            return new ImageOptimizerException(
                __('the provider service is unavailable.'),
                ImageOptimizerException::CATEGORY_UNAVAILABLE,
                self::CODE,
                $context
            );
        }

        return new ImageOptimizerException(
            __('the provider returned an invalid response.'),
            ImageOptimizerException::CATEGORY_INVALID_RESPONSE,
            self::CODE,
            $context
        );
    }

    private function normalizeMimeType(string $mimeType): string
    {
        return strtolower(trim(explode(';', $mimeType, 2)[0]));
    }
}
