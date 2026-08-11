<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Cron;

use Pelaquin\GalleryImageOptimizer\Model\JobProcessor;
use Pelaquin\GalleryImageOptimizer\Model\JobRepository;
use Pelaquin\GalleryImageOptimizer\Model\Config;
use Pelaquin\GalleryImageOptimizer\Model\Data\ProcessResult;
use Magento\Framework\Lock\LockManagerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

class ProcessOptimizationJobs
{
    private const LOCK_NAME = 'bp_gallery_image_optimizer_process';
    private const BATCH_SIZE = 3;
    private const MAXIMUM_BATCH_SECONDS = 330;

    public function __construct(
        private readonly JobRepository $jobRepository,
        private readonly JobProcessor $jobProcessor,
        private readonly Config $config,
        private readonly LockManagerInterface $lockManager,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): ProcessResult
    {
        if (!$this->lockManager->lock(self::LOCK_NAME, 0)) {
            return new ProcessResult(false, 0, 0, false);
        }

        $processedJobs = 0;
        $purgedJobs = 0;
        $startedAt = microtime(true);
        try {
            $this->jobRepository->recoverStaleJobs();
            $purgedJobs = $this->jobRepository->purgeFinished($this->config->getRetentionDays());

            for ($processed = 0; $processed < self::BATCH_SIZE; $processed++) {
                if (microtime(true) - $startedAt >= self::MAXIMUM_BATCH_SECONDS) {
                    break;
                }

                $job = $this->jobRepository->claimNext();
                if ($job === null) {
                    break;
                }

                $this->jobProcessor->process($job);
                $processedJobs++;
            }
        } catch (Throwable $exception) {
            $this->logger->critical(
                'The asynchronous image optimization cron failed.',
                ['exception' => $exception]
            );

            return new ProcessResult(true, $processedJobs, $purgedJobs, true);
        } finally {
            $this->lockManager->unlock(self::LOCK_NAME);
        }

        return new ProcessResult(true, $processedJobs, $purgedJobs, false);
    }
}
