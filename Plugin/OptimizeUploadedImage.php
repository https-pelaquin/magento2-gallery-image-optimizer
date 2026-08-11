<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Plugin;

use Pelaquin\GalleryImageOptimizer\Api\OptimizationSchedulerInterface;
use Pelaquin\GalleryImageOptimizer\Model\Exception\ImageOptimizerException;
use Pelaquin\GalleryImageOptimizer\Model\Provider\Pool;
use Magento\Framework\File\Uploader;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Phrase;
use Psr\Log\LoggerInterface;
use Throwable;

class OptimizeUploadedImage
{
    public function __construct(
        private readonly OptimizationSchedulerInterface $optimizationScheduler,
        private readonly Pool $providerPool,
        private readonly ManagerInterface $messageManager,
        private readonly LoggerInterface $logger
    ) {
    }

    public function aroundSave(
        Uploader $subject,
        callable $proceed,
        $destinationFolder,
        $newFileName = null
    ): array|bool {
        $result = $proceed($destinationFolder, $newFileName);
        if (!is_array($result) || empty($result['path']) || empty($result['file'])) {
            return $result;
        }

        $absolutePath = rtrim((string)$result['path'], '/\\')
            . DIRECTORY_SEPARATOR
            . ltrim((string)$result['file'], '/\\');

        try {
            $this->optimizationScheduler->schedule($absolutePath);
        } catch (ImageOptimizerException $exception) {
            $this->reportFailure($absolutePath, $exception);
        } catch (Throwable $exception) {
            try {
                $this->logger->error(
                    'Unexpected image optimization scheduling failure.',
                    [
                        'file' => $absolutePath,
                        'exception' => $exception
                    ]
                );
            } catch (Throwable) {
                // O upload já foi concluído; uma falha do logger não pode invalidar a resposta.
            }

            $this->addWarningSafely(
                __(
                    'The image "%1" was saved, but its optimization could not be scheduled.',
                    basename($absolutePath)
                )
            );
        }

        return $result;
    }

    private function reportFailure(
        string $absolutePath,
        ImageOptimizerException $exception
    ): void {
        $providerLabel = $this->getProviderLabel($exception->getProviderCode());
        $context = array_merge(
            [
                'file' => $absolutePath,
                'provider' => $exception->getProviderCode(),
                'category' => $exception->getCategory(),
                'exception' => $exception
            ],
            $exception->getLogContext()
        );

        try {
            if ($exception->getCategory() === ImageOptimizerException::CATEGORY_UNSUPPORTED) {
                $this->logger->notice('Image format is not supported by the selected provider.', $context);
            } else {
                $this->logger->error('Image optimization failed.', $context);
            }
        } catch (Throwable) {
            // O upload já foi concluído; uma falha do logger não pode invalidar a resposta.
        }

        $this->addWarningSafely(
            __(
                'The image "%1" was saved, but its optimization by %2 could not be scheduled: %3',
                basename($absolutePath),
                $providerLabel,
                $exception->getMessage()
            )
        );
    }

    private function addWarningSafely(Phrase $message): void
    {
        try {
            $this->messageManager->addWarningMessage($message);
        } catch (Throwable) {
            // O upload já foi concluído; uma falha na mensagem não pode invalidar a resposta.
        }
    }

    private function getProviderLabel(string $providerCode): string
    {
        try {
            return (string)$this->providerPool->get($providerCode)->getLabel();
        } catch (Throwable) {
            return (string)__('the selected provider');
        }
    }
}
