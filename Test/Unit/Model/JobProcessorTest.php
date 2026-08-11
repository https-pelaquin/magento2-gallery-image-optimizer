<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Test\Unit\Model;

use Pelaquin\GalleryImageOptimizer\Model\AdminFailureNotifier;
use Pelaquin\GalleryImageOptimizer\Model\Data\OptimizationResult;
use Pelaquin\GalleryImageOptimizer\Model\Exception\ImageOptimizerException;
use Pelaquin\GalleryImageOptimizer\Model\ImageOptimizer;
use Pelaquin\GalleryImageOptimizer\Model\JobPathResolver;
use Pelaquin\GalleryImageOptimizer\Model\JobProcessor;
use Pelaquin\GalleryImageOptimizer\Model\JobRepository;
use Pelaquin\GalleryImageOptimizer\Model\Job\Status;
use Pelaquin\GalleryImageOptimizer\Model\Provider\Tinify\Config as TinifyConfig;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadInterface;
use Magento\Framework\Phrase;
use Magento\MediaGallerySynchronizationApi\Api\SynchronizeFilesInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[AllowMockObjectsWithoutExpectations]
class JobProcessorTest extends TestCase
{
        public function testRetriesSynchronizationWithoutReoptimizingTheImage(): void
        {
                $jobRepository = $this->createMock(JobRepository::class);
                $pathResolver = $this->createMock(JobPathResolver::class);
                $imageOptimizer = $this->createMock(ImageOptimizer::class);
                $filesystem = $this->createMock(Filesystem::class);
                $synchronizeFiles = $this->createMock(SynchronizeFilesInterface::class);
                $failureNotifier = $this->createMock(AdminFailureNotifier::class);
                $logger = $this->createMock(LoggerInterface::class);
                $lockToken = '12345678901234567890123456789012';
                $job = [
                        'job_id' => 9,
                        'lock_token' => $lockToken,
                        'provider_code' => 'tinify',
                        'attempts' => 1,
                        'previous_status' => Status::SYNC_PENDING,
                        'resolved_path' => 'catalog/product/photo.jpg',
                        'optimized_hash' => str_repeat('a', 64)
                ];

                $pathResolver->expects(self::once())
                        ->method('resolveOptimized')
                        ->with($job)
                        ->willReturn('catalog/product/photo.jpg');
                $imageOptimizer->expects(self::never())->method('optimize');
                $jobRepository->expects(self::once())
                        ->method('markSyncPending')
                        ->with(9, $lockToken);
                $synchronizeFiles->expects(self::once())
                        ->method('execute')
                        ->with(['catalog/product/photo.jpg'])
                        ->willThrowException(new RuntimeException('Synchronization failed.'));
                $jobRepository->expects(self::once())
                        ->method('markSyncRetry')
                        ->with(9, $lockToken, 300, 'The Media Gallery synchronization failed.');

                $processor = new JobProcessor(
                        $jobRepository,
                        $pathResolver,
                        $imageOptimizer,
                        $filesystem,
                        $synchronizeFiles,
                        $failureNotifier,
                        $logger
                );

                $processor->process($job);
        }

        public function testDefersTinifyJobsWithoutConsumingAnAttemptWhenMonthlyQuotaIsReached(): void
        {
                $jobRepository = $this->createMock(JobRepository::class);
                $pathResolver = $this->createMock(JobPathResolver::class);
                $imageOptimizer = $this->createMock(ImageOptimizer::class);
                $filesystem = $this->createMock(Filesystem::class);
                $mediaDirectory = $this->createMock(ReadInterface::class);
                $synchronizeFiles = $this->createMock(SynchronizeFilesInterface::class);
                $failureNotifier = $this->createMock(AdminFailureNotifier::class);
                $logger = $this->createMock(LoggerInterface::class);
                $lockToken = '12345678901234567890123456789012';
                $job = [
                        'job_id' => 12,
                        'lock_token' => $lockToken,
                        'file_path' => 'wysiwyg/photo.jpg',
                        'content_hash' => str_repeat('a', 64),
                        'provider_code' => 'tinify',
                        'attempts' => 1,
                        'previous_status' => Status::PENDING
                ];
                $quotaFailure = new ImageOptimizerException(
                        new Phrase('the provider request limit was reached.'),
                        ImageOptimizerException::CATEGORY_RATE_LIMIT,
                        'tinify',
                        ['http_status' => 429, 'api_error' => 'AccountError']
                );

                $pathResolver->method('resolve')->with($job)->willReturn('wysiwyg/photo.jpg');
                $filesystem->method('getDirectoryRead')->willReturn($mediaDirectory);
                $mediaDirectory->method('getAbsolutePath')
                        ->with('wysiwyg/photo.jpg')
                        ->willReturn('/media/wysiwyg/photo.jpg');
                $imageOptimizer->method('optimize')->willThrowException($quotaFailure);
                $jobRepository->expects(self::once())
                        ->method('deferForMonthlyQuota')
                        ->with(12, $lockToken, 'tinify', 'the provider request limit was reached.')
                        ->willReturn('2026-09-01 00:05:00');
                $jobRepository->expects(self::never())->method('markRetry');
                $jobRepository->expects(self::never())->method('markFailed');
                $failureNotifier->expects(self::never())->method('notify');

                $processor = new JobProcessor(
                        $jobRepository,
                        $pathResolver,
                        $imageOptimizer,
                        $filesystem,
                        $synchronizeFiles,
                        $failureNotifier,
                        $logger
                );

                $processor->process($job);
        }

        public function testDefersPendingTinifyJobsAfterConfiguredCompressionLimit(): void
        {
                $jobRepository = $this->createMock(JobRepository::class);
                $pathResolver = $this->createMock(JobPathResolver::class);
                $imageOptimizer = $this->createMock(ImageOptimizer::class);
                $filesystem = $this->createMock(Filesystem::class);
                $mediaDirectory = $this->createMock(ReadInterface::class);
                $synchronizeFiles = $this->createMock(SynchronizeFilesInterface::class);
                $failureNotifier = $this->createMock(AdminFailureNotifier::class);
                $logger = $this->createMock(LoggerInterface::class);
                $tinifyConfig = $this->createMock(TinifyConfig::class);
                $lockToken = '12345678901234567890123456789012';
                $job = [
                        'job_id' => 13,
                        'lock_token' => $lockToken,
                        'file_path' => 'wysiwyg/photo.jpg',
                        'content_hash' => str_repeat('b', 64),
                        'provider_code' => 'tinify',
                        'attempts' => 1,
                        'previous_status' => Status::PENDING,
                        'store_id' => null
                ];
                $result = new OptimizationResult(
                        'tinify',
                        'optimized',
                        'image/jpeg',
                        1000,
                        500,
                        500
                );

                $pathResolver->method('resolve')->with($job)->willReturn('wysiwyg/photo.jpg');
                $filesystem->method('getDirectoryRead')->willReturn($mediaDirectory);
                $mediaDirectory->method('getAbsolutePath')
                        ->with('wysiwyg/photo.jpg')
                        ->willReturn('/media/wysiwyg/photo.jpg');
                $imageOptimizer->method('optimize')->willReturn($result);
                $jobRepository->expects(self::once())->method('markSyncPending')->with(13, $lockToken);
                $synchronizeFiles->expects(self::once())->method('execute')->with(['wysiwyg/photo.jpg']);
                $jobRepository->expects(self::once())->method('markCompleted')->with(13, $lockToken);
                $tinifyConfig->expects(self::once())
                        ->method('getMonthlyCompressionLimit')
                        ->with(null)
                        ->willReturn(500);
                $jobRepository->expects(self::once())
                        ->method('deferProviderJobsUntilNextMonth')
                        ->with('tinify', 'The configured Tinify monthly compression limit was reached.')
                        ->willReturn([
                                'next_attempt_at' => '2026-09-01 00:05:00',
                                'deferred_jobs' => 4
                        ]);

                $processor = new JobProcessor(
                        $jobRepository,
                        $pathResolver,
                        $imageOptimizer,
                        $filesystem,
                        $synchronizeFiles,
                        $failureNotifier,
                        $logger,
                        $tinifyConfig
                );

                $processor->process($job);
        }
}
