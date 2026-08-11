<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Model;

use Exception;
use Pelaquin\GalleryImageOptimizer\Api\Data\OptimizationResultInterface;
use Pelaquin\GalleryImageOptimizer\Api\ImageOptimizerInterface;
use Pelaquin\GalleryImageOptimizer\Model\Exception\ImageOptimizerException;
use Pelaquin\GalleryImageOptimizer\Model\Provider\Pool;
use Magento\Framework\File\Mime;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Image\AdapterFactory;

class ImageOptimizer implements ImageOptimizerInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly Pool $providerPool,
        private readonly File $file,
        private readonly Mime $mime,
        private readonly AdapterFactory $adapterFactory
    ) {
    }

    public function optimize(
        string $absolutePath,
        ?int $storeId = null,
        ?string $providerCode = null,
        ?string $expectedContentHash = null,
        ?callable $beforeReplace = null
    ): ?OptimizationResultInterface {
        if (!$this->config->isEnabled($storeId)) {
            return null;
        }

        $mimeType = $this->getMimeType($absolutePath);
        if (!str_starts_with($mimeType, 'image/')) {
            return null;
        }

        $providerCode = $providerCode ?? $this->config->getProviderCode($storeId);
        try {
            $provider = $this->providerPool->get($providerCode);
        } catch (Exception $exception) {
            throw new ImageOptimizerException(
                __('the selected provider is not available.'),
                ImageOptimizerException::CATEGORY_CONFIGURATION,
                $providerCode,
                ['provider' => $providerCode, 'stage' => 'configuration'],
                $exception
            );
        }

        if (!$provider->supports($mimeType)) {
            throw new ImageOptimizerException(
                __('the image format %1 is not supported.', $mimeType),
                ImageOptimizerException::CATEGORY_UNSUPPORTED,
                $provider->getCode(),
                [
                    'provider' => $provider->getCode(),
                    'mime_type' => $mimeType,
                    'stage' => 'format_validation'
                ]
            );
        }

        try {
            $fileStat = $this->file->stat($absolutePath);
            $fileSize = (int)($fileStat['size'] ?? 0);
        } catch (Exception $exception) {
            throw new ImageOptimizerException(
                __('the original image could not be read.'),
                ImageOptimizerException::CATEGORY_FILE,
                $provider->getCode(),
                ['stage' => 'read_original_size'],
                $exception
            );
        }

        if ($fileSize < 1 || $fileSize > $this->config->getMaxInputBytes($storeId)) {
            throw new ImageOptimizerException(
                __('the image exceeds the configured safety limit.'),
                ImageOptimizerException::CATEGORY_LIMIT,
                $provider->getCode(),
                ['stage' => 'input_size_validation', 'file_size' => $fileSize]
            );
        }

        try {
            $originalContent = $this->file->fileGetContents($absolutePath);
            $originalDimensions = $this->getDimensions($absolutePath);
        } catch (Exception $exception) {
            throw new ImageOptimizerException(
                __('the original image could not be read.'),
                ImageOptimizerException::CATEGORY_FILE,
                $provider->getCode(),
                ['stage' => 'read_original', 'mime_type' => $mimeType],
                $exception
            );
        }

        $result = $provider->optimize(
            $originalContent,
            $mimeType,
            $this->config->getTimeout($storeId),
            $storeId
        );

        $this->validateProviderResult($result, $provider->getCode(), $mimeType);
        if ($result->getOptimizedSize() > $this->config->getMaxOutputBytes($storeId)) {
            throw new ImageOptimizerException(
                __('the provider returned an image that exceeds the configured safety limit.'),
                ImageOptimizerException::CATEGORY_LIMIT,
                $provider->getCode(),
                ['stage' => 'output_size_validation', 'optimized_size' => $result->getOptimizedSize()]
            );
        }
        $temporaryPath = $this->createTemporaryPath($absolutePath);

        try {
            $this->file->filePutContents($temporaryPath, $result->getContent());
            $optimizedMimeType = $this->getMimeType($temporaryPath);
            $optimizedDimensions = $this->getDimensions($temporaryPath);

            if ($optimizedMimeType !== $mimeType || $optimizedDimensions !== $originalDimensions) {
                throw new ImageOptimizerException(
                    __('the provider returned an invalid image.'),
                    ImageOptimizerException::CATEGORY_INVALID_RESPONSE,
                    $provider->getCode(),
                    [
                        'stage' => 'image_validation',
                        'original_mime_type' => $mimeType,
                        'optimized_mime_type' => $optimizedMimeType,
                        'original_dimensions' => implode('x', $originalDimensions),
                        'optimized_dimensions' => implode('x', $optimizedDimensions)
                    ]
                );
            }

            $this->assertOriginalUnchanged(
                $absolutePath,
                $expectedContentHash,
                $provider->getCode()
            );

            if ($beforeReplace !== null) {
                $beforeReplace(hash('sha256', $result->getContent()));
            }

            if (!$this->file->rename($temporaryPath, $absolutePath)) {
                throw new ImageOptimizerException(
                    __('the optimized image could not be saved.'),
                    ImageOptimizerException::CATEGORY_FILE,
                    $provider->getCode(),
                    ['stage' => 'atomic_replace']
                );
            }
        } catch (ImageOptimizerException $exception) {
            throw $exception;
        } catch (Exception $exception) {
            throw new ImageOptimizerException(
                __('the optimized image could not be saved.'),
                ImageOptimizerException::CATEGORY_FILE,
                $provider->getCode(),
                ['stage' => 'write_optimized'],
                $exception
            );
        } finally {
            if ($this->file->isExists($temporaryPath)) {
                try {
                    $this->file->deleteFile($temporaryPath);
                } catch (Exception) {
                    // A falha na limpeza não deve substituir o erro original nem afetar a imagem salva.
                }
            }
        }

        return $result;
    }

    private function assertOriginalUnchanged(
        string $absolutePath,
        ?string $expectedContentHash,
        string $providerCode
    ): void {
        if ($expectedContentHash === null) {
            return;
        }

        try {
            $currentContent = $this->file->fileGetContents($absolutePath);
        } catch (Exception $exception) {
            throw new ImageOptimizerException(
                __('the original image changed before optimization was completed.'),
                ImageOptimizerException::CATEGORY_STALE,
                $providerCode,
                ['stage' => 'atomic_replace_validation'],
                $exception
            );
        }

        if (!hash_equals($expectedContentHash, hash('sha256', $currentContent))) {
            throw new ImageOptimizerException(
                __('the original image changed before optimization was completed.'),
                ImageOptimizerException::CATEGORY_STALE,
                $providerCode,
                ['stage' => 'atomic_replace_validation']
            );
        }
    }

    private function validateProviderResult(
        OptimizationResultInterface $result,
        string $providerCode,
        string $originalMimeType
    ): void {
        if ($result->getProviderCode() !== $providerCode
            || $this->normalizeMimeType($result->getMimeType()) !== $originalMimeType
            || $result->getContent() === ''
            || $result->getOptimizedSize() !== strlen($result->getContent())
        ) {
            throw new ImageOptimizerException(
                __('the provider returned an invalid response.'),
                ImageOptimizerException::CATEGORY_INVALID_RESPONSE,
                $providerCode,
                ['stage' => 'provider_result_validation']
            );
        }
    }

    /**
     * @return int[]
     */
    private function getDimensions(string $path): array
    {
        $adapter = $this->adapterFactory->create();
        $adapter->open($path);

        return [
            (int)$adapter->getOriginalWidth(),
            (int)$adapter->getOriginalHeight()
        ];
    }

    private function getMimeType(string $path): string
    {
        return $this->normalizeMimeType($this->mime->getMimeType($path));
    }

    private function normalizeMimeType(string $mimeType): string
    {
        return strtolower(trim(explode(';', $mimeType, 2)[0]));
    }

    private function createTemporaryPath(string $absolutePath): string
    {
        $extension = pathinfo($absolutePath, PATHINFO_EXTENSION);
        $suffix = bin2hex(random_bytes(8));

        return dirname($absolutePath)
            . DIRECTORY_SEPARATOR
            . '.'
            . basename($absolutePath)
            . '.image-optimizer-'
            . $suffix
            . ($extension !== '' ? '.' . $extension : '');
    }
}
