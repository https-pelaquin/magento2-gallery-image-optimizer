<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Model;

use Pelaquin\GalleryImageOptimizer\Model\Exception\ImageOptimizerException;
use Pelaquin\GalleryImageOptimizer\Model\Job\Status;
use Pelaquin\GalleryImageOptimizer\Model\Provider\Tinify;
use Pelaquin\GalleryImageOptimizer\Model\Provider\Tinify\Config as TinifyConfig;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\MediaGallerySynchronizationApi\Api\SynchronizeFilesInterface;
use Psr\Log\LoggerInterface;
use Throwable;

class JobProcessor
{
    private const MAX_ATTEMPTS = 3;
    private const RETRY_DELAYS = [300, 900];
    private const RETRYABLE_CATEGORIES = [
        ImageOptimizerException::CATEGORY_UNAVAILABLE,
        ImageOptimizerException::CATEGORY_RATE_LIMIT,
        ImageOptimizerException::CATEGORY_STALE
    ];

    public function __construct(
        private readonly JobRepository $jobRepository,
        private readonly JobPathResolver $pathResolver,
        private readonly ImageOptimizer $imageOptimizer,
        private readonly Filesystem $filesystem,
        private readonly SynchronizeFilesInterface $synchronizeFiles,
        private readonly AdminFailureNotifier $failureNotifier,
        private readonly LoggerInterface $logger,
        private readonly ?TinifyConfig $tinifyConfig = null
    ) {
    }

    public function process(array $job): void
    {
        $previousStatus = (string)($job['previous_status'] ?? '');
        if ($previousStatus === Status::SYNC_PENDING
            || ($previousStatus === Status::PREPARED && $this->pathResolver->resolveOptimized($job) !== null)
        ) {
            $this->resumeSynchronization($job);

            return;
        }

        $jobId = (int)$job['job_id'];
        $lockToken = (string)$job['lock_token'];
        try {
            $relativePath = $this->pathResolver->resolve($job);
        } catch (Throwable $exception) {
            $this->handleFailure(
                $job,
                new ImageOptimizerException(
                    __('the image path could not be resolved.'),
                    ImageOptimizerException::CATEGORY_UNAVAILABLE,
                    (string)$job['provider_code'],
                    ['stage' => 'path_resolution'],
                    $exception
                )
            );

            return;
        }

        if ($relativePath === null) {
            $this->jobRepository->markDiscarded(
                $jobId,
                $lockToken,
                'The file was removed, moved without a known reference, or changed after scheduling.'
            );
            $this->logger->notice(
                'Image optimization job discarded because the original file changed.',
                $this->getLogContext($job)
            );

            return;
        }

        $absolutePath = $this->filesystem
            ->getDirectoryRead(DirectoryList::MEDIA)
            ->getAbsolutePath($relativePath);

        try {
            $result = $this->imageOptimizer->optimize(
                $absolutePath,
                isset($job['store_id']) ? (int)$job['store_id'] : null,
                (string)$job['provider_code'],
                (string)$job['content_hash'],
                function (string $optimizedHash) use ($jobId, $lockToken, $relativePath): void {
                    $this->jobRepository->markPrepared(
                        $jobId,
                        $lockToken,
                        $relativePath,
                        $optimizedHash
                    );
                }
            );

            if ($result === null) {
                $this->jobRepository->markDiscarded(
                    $jobId,
                    $lockToken,
                    'The module was disabled before the job was processed.'
                );

                return;
            }

            try {
                $this->jobRepository->markSyncPending($jobId, $lockToken);
            } catch (Throwable $exception) {
                // O estado PREPARED permite retomar a sincronização sem reprocessar a imagem.
                $this->logger->critical(
                    'Image optimization was saved but could not be prepared for Media Gallery synchronization.',
                    array_merge($this->getLogContext($job), ['exception' => $exception])
                );

                return;
            }

            try {
                $this->synchronizeFiles->execute([$relativePath]);
            } catch (Throwable $exception) {
                $this->handleSynchronizationFailure($job, $exception);

                return;
            }

            try {
                $this->jobRepository->markCompleted($jobId, $lockToken);
            } catch (Throwable $exception) {
                // SYNC_PENDING será recuperado no próximo ciclo; repetir a sincronização é seguro.
                $this->logger->critical(
                    'Media Gallery synchronization completed but the job status could not be persisted.',
                    array_merge($this->getLogContext($job), ['exception' => $exception])
                );

                return;
            }
            $this->logger->info(
                'Image optimization completed.',
                array_merge(
                    $this->getLogContext($job),
                    [
                        'original_size' => $result->getOriginalSize(),
                        'optimized_size' => $result->getOptimizedSize()
                    ]
                )
            );
            $this->deferJobsWhenConfiguredLimitIsReached($job, $result->getCompressionCount());
        } catch (ImageOptimizerException $exception) {
            $this->handleFailure($job, $exception);
        } catch (Throwable $exception) {
            $this->handleFailure(
                $job,
                new ImageOptimizerException(
                    __('an unexpected error occurred.'),
                    ImageOptimizerException::CATEGORY_UNAVAILABLE,
                    (string)$job['provider_code'],
                    ['stage' => 'background_processing'],
                    $exception
                )
            );
        }
    }

    private function resumeSynchronization(array $job): void
    {
        $jobId = (int)$job['job_id'];
        $lockToken = (string)$job['lock_token'];
        $relativePath = $this->pathResolver->resolveOptimized($job);
        if ($relativePath === null) {
            $this->jobRepository->markDiscarded(
                $jobId,
                $lockToken,
                'The optimized file could not be verified after an interrupted process.'
            );

            return;
        }

        try {
            $this->jobRepository->markSyncPending($jobId, $lockToken);
            $this->synchronizeFiles->execute([$relativePath]);
            $this->jobRepository->markCompleted($jobId, $lockToken);
            $this->logger->info('Media Gallery synchronization resumed.', $this->getLogContext($job));
        } catch (Throwable $exception) {
            $this->handleSynchronizationFailure($job, $exception);
        }
    }

    private function handleFailure(array $job, ImageOptimizerException $exception): void
    {
        $attempts = (int)$job['attempts'];
        $context = array_merge(
            $this->getLogContext($job),
            [
                'category' => $exception->getCategory(),
                'exception' => $exception
            ],
            $exception->getLogContext()
        );

        if ($this->isMonthlyQuotaFailure($job, $exception)) {
            $nextAttemptAt = $this->jobRepository->deferForMonthlyQuota(
                (int)$job['job_id'],
                (string)$job['lock_token'],
                (string)$job['provider_code'],
                $exception->getMessage()
            );
            $context['next_attempt_at'] = $nextAttemptAt;
            $this->logger->warning('Tinify monthly quota was reached; provider jobs were deferred.', $context);

            return;
        }

        if ($this->shouldRetry($exception, $attempts)) {
            $delaySeconds = self::RETRY_DELAYS[$attempts - 1];
            $this->jobRepository->markRetry(
                (int)$job['job_id'],
                (string)$job['lock_token'],
                $delaySeconds,
                $exception->getCategory(),
                $exception->getMessage()
            );
            $context['retry_in_seconds'] = $delaySeconds;
            $this->logger->warning('Image optimization will be retried.', $context);

            return;
        }

        $this->jobRepository->markFailed(
            (int)$job['job_id'],
            (string)$job['lock_token'],
            $exception->getCategory(),
            $exception->getMessage()
        );
        $this->logger->error('Asynchronous image optimization failed.', $context);
        $this->notifyFailure($job, $exception);
    }

    private function handleSynchronizationFailure(array $job, Throwable $exception): void
    {
        $attempts = (int)$job['attempts'];
        if ($attempts < self::MAX_ATTEMPTS) {
            $delaySeconds = self::RETRY_DELAYS[$attempts - 1];
            $this->jobRepository->markSyncRetry(
                (int)$job['job_id'],
                (string)$job['lock_token'],
                $delaySeconds,
                'The Media Gallery synchronization failed.'
            );
            $this->logger->warning(
                'Media Gallery synchronization will be retried.',
                array_merge($this->getLogContext($job), ['exception' => $exception])
            );

            return;
        }

        $failure = new ImageOptimizerException(
            __('the Media Gallery synchronization failed.'),
            ImageOptimizerException::CATEGORY_UNAVAILABLE,
            (string)$job['provider_code'],
            ['stage' => 'media_gallery_sync'],
            $exception
        );
        $this->jobRepository->markFailed(
            (int)$job['job_id'],
            (string)$job['lock_token'],
            $failure->getCategory(),
            $failure->getMessage()
        );
        $this->notifyFailure($job, $failure);
    }

    private function notifyFailure(array $job, ImageOptimizerException $exception): void
    {
        try {
            $this->failureNotifier->notify($job, $exception);
        } catch (Throwable $notificationException) {
            $this->logger->error(
                'The image optimization Admin notification could not be created.',
                array_merge($this->getLogContext($job), ['exception' => $notificationException])
            );
        }
    }

    private function shouldRetry(ImageOptimizerException $exception, int $attempts): bool
    {
        return $attempts < self::MAX_ATTEMPTS
            && in_array($exception->getCategory(), self::RETRYABLE_CATEGORIES, true);
    }

    private function isMonthlyQuotaFailure(array $job, ImageOptimizerException $exception): bool
    {
        $apiError = strtolower((string)($exception->getLogContext()['api_error'] ?? ''));

        return (string)($job['provider_code'] ?? '') === Tinify::CODE
            && $exception->getCategory() === ImageOptimizerException::CATEGORY_RATE_LIMIT
            && in_array($apiError, ['accounterror', 'account_error'], true);
    }

    private function deferJobsWhenConfiguredLimitIsReached(array $job, ?int $compressionCount): void
    {
        if ($this->tinifyConfig === null
            || (string)($job['provider_code'] ?? '') !== Tinify::CODE
            || $compressionCount === null
        ) {
            return;
        }

        $storeId = isset($job['store_id']) ? (int)$job['store_id'] : null;
        $monthlyLimit = $this->tinifyConfig->getMonthlyCompressionLimit($storeId);
        if ($monthlyLimit === 0 || $compressionCount < $monthlyLimit) {
            return;
        }

        try {
            $deferred = $this->jobRepository->deferProviderJobsUntilNextMonth(
                Tinify::CODE,
                'The configured Tinify monthly compression limit was reached.'
            );
            $this->logger->notice(
                'Configured Tinify monthly compression limit was reached; provider jobs were deferred.',
                array_merge(
                    $this->getLogContext($job),
                    [
                        'compression_count' => $compressionCount,
                        'configured_limit' => $monthlyLimit,
                        'deferred_jobs' => (int)$deferred['deferred_jobs'],
                        'next_attempt_at' => (string)$deferred['next_attempt_at']
                    ]
                )
            );
        } catch (Throwable $exception) {
            // A imagem já foi concluída; uma falha no adiamento não pode reabrir o job finalizado.
            $this->logger->error(
                'Tinify provider jobs could not be deferred after reaching the configured limit.',
                array_merge($this->getLogContext($job), ['exception' => $exception])
            );
        }
    }

    private function getLogContext(array $job): array
    {
        return [
            'job_id' => (int)($job['job_id'] ?? 0),
            'file' => (string)($job['file_path'] ?? ''),
            'provider' => (string)($job['provider_code'] ?? ''),
            'store_id' => isset($job['store_id']) ? (int)$job['store_id'] : null,
            'attempt' => (int)($job['attempts'] ?? 0)
        ];
    }
}
