<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Model;

use Pelaquin\GalleryImageOptimizer\Model\Job\Status;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\DuplicateException;
use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Stdlib\DateTime\DateTime;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Throwable;

class JobRepository
{
    private const TABLE_NAME = 'bp_gallery_image_optimizer_job';
    private const STALE_JOB_SECONDS = 600;
    private const PURGE_BATCH_SIZE = 100;

    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly DateTime $dateTime
    ) {
    }

    public function schedule(
        string $relativePath,
        string $contentHash,
        string $mediaHash,
        ?int $storeId,
        string $providerCode
    ): bool {
        // A mídia é global; o primeiro job ativo define a política aplicada ao arquivo físico.
        $activeKey = $this->getActiveKey($relativePath, $contentHash);
        $now = $this->dateTime->gmtDate();
        $nextAttemptAt = $this->dateTime->gmtDate(
            null,
            $this->dateTime->gmtTimestamp() + 60
        );

        $affectedRows = $this->getConnection()->insertOnDuplicate(
            $this->getTableName(),
            [
                'active_key' => $activeKey,
                'file_path' => $relativePath,
                'content_hash' => $contentHash,
                'media_hash' => $mediaHash,
                'store_id' => $storeId,
                'provider_code' => $providerCode,
                'status' => Status::PENDING,
                'attempts' => 0,
                'next_attempt_at' => $nextAttemptAt,
                'created_at' => $now,
                'updated_at' => $now
            ],
            ['updated_at']
        );

        return $affectedRows === 1;
    }

    public function hasScheduledOrOptimized(string $relativePath, string $contentHash): bool
    {
        $connection = $this->getConnection();
        $activeKey = $this->getActiveKey($relativePath, $contentHash);
        $activeSelect = $connection->select()
            ->from($this->getTableName(), 'job_id')
            ->where('active_key = ?', $activeKey)
            ->limit(1);
        if ($connection->fetchOne($activeSelect) !== false) {
            return true;
        }

        $completedSelect = $connection->select()
            ->from($this->getTableName(), 'job_id')
            ->where('status = ?', Status::COMPLETED)
            ->where('optimized_hash = ?', $contentHash)
            ->where('resolved_path = ? OR (resolved_path IS NULL AND file_path = ?)', $relativePath)
            ->limit(1);

        return $connection->fetchOne($completedSelect) !== false;
    }

    public function countActiveJobs(): int
    {
        $select = $this->getConnection()->select()
            ->from($this->getTableName(), 'COUNT(*)')
            ->where('status IN (?)', [
                Status::PENDING,
                Status::RETRY,
                Status::PROCESSING,
                Status::PREPARED,
                Status::SYNC_PENDING
            ]);

        return (int)$this->getConnection()->fetchOne($select);
    }

    public function recoverStaleJobs(): void
    {
        $staleBefore = $this->dateTime->gmtDate(
            null,
            $this->dateTime->gmtTimestamp() - self::STALE_JOB_SECONDS
        );
        $now = $this->dateTime->gmtDate();

        $this->getConnection()->update(
            $this->getTableName(),
            [
                'status' => Status::RETRY,
                'next_attempt_at' => $now,
                'locked_at' => null,
                'lock_token' => null,
                'last_error_category' => 'interrupted',
                'last_error_message' => 'The previous process was interrupted.'
            ],
            [
                'status = ?' => Status::PROCESSING,
                'locked_at < ?' => $staleBefore
            ]
        );

        $this->getConnection()->update(
            $this->getTableName(),
            [
                'next_attempt_at' => $now,
                'locked_at' => null,
                'lock_token' => null,
                'last_error_category' => 'interrupted',
                'last_error_message' => 'The previous process was interrupted after replacing the file.'
            ],
            [
                'status IN (?)' => [Status::PREPARED, Status::SYNC_PENDING],
                'locked_at < ?' => $staleBefore
            ]
        );
    }

    public function claimNext(): ?array
    {
        $connection = $this->getConnection();
        $connection->beginTransaction();

        try {
            $select = $connection->select()
                ->from($this->getTableName())
                ->where('status IN (?)', [
                    Status::PENDING,
                    Status::RETRY,
                    Status::PREPARED,
                    Status::SYNC_PENDING
                ])
                ->where('(next_attempt_at IS NULL OR next_attempt_at <= ?)', $this->dateTime->gmtDate())
                ->order(['next_attempt_at ASC', 'job_id ASC'])
                ->limit(1)
                ->forUpdate(true);
            $job = $connection->fetchRow($select);

            if (!is_array($job)) {
                $connection->commit();

                return null;
            }

            $previousStatus = (string)$job['status'];
            $lockedAt = $this->dateTime->gmtDate();
            $lockToken = bin2hex(random_bytes(16));
            $data = [
                'status' => Status::PROCESSING,
                'attempts' => new Expression('attempts + 1'),
                'locked_at' => $lockedAt,
                'lock_token' => $lockToken,
                'next_attempt_at' => null
            ];

            $connection->update(
                $this->getTableName(),
                $data,
                [
                    'job_id = ?' => (int)$job['job_id'],
                    'status = ?' => $previousStatus
                ]
            );
            $connection->commit();

            $job['previous_status'] = $previousStatus;
            $job['status'] = Status::PROCESSING;
            $job['locked_at'] = $lockedAt;
            $job['lock_token'] = $lockToken;
            $job['attempts'] = (int)$job['attempts'] + 1;

            return $job;
        } catch (Throwable $exception) {
            $connection->rollBack();
            throw $exception;
        }
    }

    public function markPrepared(
        int $jobId,
        string $lockToken,
        string $resolvedPath,
        string $optimizedHash
    ): void {
        $this->updateOwnedJob(
            $jobId,
            $lockToken,
            [
                'status' => Status::PREPARED,
                'resolved_path' => $resolvedPath,
                'optimized_hash' => $optimizedHash,
                'last_error_category' => null,
                'last_error_message' => null
            ]
        );
    }

    public function markSyncPending(int $jobId, string $lockToken): void
    {
        $this->updateOwnedJob(
            $jobId,
            $lockToken,
            [
                'status' => Status::SYNC_PENDING,
                'next_attempt_at' => null,
                'last_error_category' => null,
                'last_error_message' => null
            ]
        );
    }

    public function markRetry(
        int $jobId,
        string $lockToken,
        int $delaySeconds,
        string $category,
        string $message
    ): void {
        $this->updateOwnedJob(
            $jobId,
            $lockToken,
            [
                'status' => Status::RETRY,
                'next_attempt_at' => $this->getRetryTime($delaySeconds),
                'locked_at' => null,
                'lock_token' => null,
                'resolved_path' => null,
                'optimized_hash' => null,
                'last_error_category' => $category,
                'last_error_message' => $message
            ]
        );
    }

    public function markSyncRetry(
        int $jobId,
        string $lockToken,
        int $delaySeconds,
        string $message
    ): void {
        $this->updateOwnedJob(
            $jobId,
            $lockToken,
            [
                'status' => Status::SYNC_PENDING,
                'next_attempt_at' => $this->getRetryTime($delaySeconds),
                'locked_at' => null,
                'lock_token' => null,
                'last_error_category' => 'media_gallery_sync',
                'last_error_message' => $message
            ]
        );
    }

    public function markCompleted(int $jobId, string $lockToken): void
    {
        $this->markFinished($jobId, $lockToken, Status::COMPLETED);
    }

    public function markFailed(int $jobId, string $lockToken, string $category, string $message): void
    {
        $this->markFinished($jobId, $lockToken, Status::FAILED, $category, $message);
    }

    public function markDiscarded(int $jobId, string $lockToken, string $message): void
    {
        $this->markFinished($jobId, $lockToken, Status::DISCARDED, 'stale_file', $message);
    }

    public function deferForMonthlyQuota(
        int $jobId,
        string $lockToken,
        string $providerCode,
        string $message
    ): string {
        $nextAttemptAt = $this->getNextCalendarMonth();
        $this->updateOwnedJob(
            $jobId,
            $lockToken,
            [
                'status' => Status::RETRY,
                'attempts' => new Expression('GREATEST(attempts - 1, 0)'),
                'next_attempt_at' => $nextAttemptAt,
                'locked_at' => null,
                'lock_token' => null,
                'resolved_path' => null,
                'optimized_hash' => null,
                'last_error_category' => 'monthly_quota',
                'last_error_message' => $message
            ]
        );
        $this->deferProviderJobsUntil($providerCode, $nextAttemptAt, $message);

        return $nextAttemptAt;
    }

    public function deferProviderJobsUntilNextMonth(string $providerCode, string $message): array
    {
        $nextAttemptAt = $this->getNextCalendarMonth();

        return [
            'next_attempt_at' => $nextAttemptAt,
            'deferred_jobs' => $this->deferProviderJobsUntil($providerCode, $nextAttemptAt, $message)
        ];
    }

    /**
     * @param int[] $jobIds
     */
    public function expedite(array $jobIds): int
    {
        if ($jobIds === []) {
            return 0;
        }

        // ponytail: IN sem lotes; o teto atual é 5000 jobs ativos. Usar array_chunk se o volume crescer.
        // NULL vem antes de qualquer data no ORDER BY de claimNext(), colocando o job na frente da fila.
        return $this->getConnection()->update(
            $this->getTableName(),
            [
                'next_attempt_at' => null,
                'updated_at' => $this->dateTime->gmtDate()
            ],
            [
                'job_id IN (?)' => $jobIds,
                'status IN (?)' => [Status::PENDING, Status::RETRY]
            ]
        );
    }

    /**
     * @param int[] $jobIds
     */
    public function reopenFailed(array $jobIds): int
    {
        if ($jobIds === []) {
            return 0;
        }

        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getTableName(), ['job_id', 'file_path', 'content_hash'])
            ->where('job_id IN (?)', $jobIds)
            ->where('status = ?', Status::FAILED);
        $now = $this->dateTime->gmtDate();
        $reopenedJobs = 0;

        foreach ($connection->fetchAll($select) as $job) {
            try {
                $reopenedJobs += $connection->update(
                    $this->getTableName(),
                    [
                        'active_key' => $this->getActiveKey((string)$job['file_path'], (string)$job['content_hash']),
                        'status' => Status::PENDING,
                        'attempts' => 0,
                        'next_attempt_at' => null,
                        'locked_at' => null,
                        'lock_token' => null,
                        'resolved_path' => null,
                        'optimized_hash' => null,
                        'last_error_category' => null,
                        'last_error_message' => null,
                        'completed_at' => null,
                        'updated_at' => $now
                    ],
                    [
                        'job_id = ?' => (int)$job['job_id'],
                        'status = ?' => Status::FAILED
                    ]
                );
            } catch (DuplicateException) {
                // Outro job ativo já cobre o mesmo arquivo e conteúdo.
            }
        }

        return $reopenedJobs;
    }

    public function purgeFinished(int $retentionDays): int
    {
        $before = $this->dateTime->gmtDate(
            null,
            $this->dateTime->gmtTimestamp() - ($retentionDays * 86400)
        );

        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getTableName(), ['job_id'])
            ->where('status IN (?)', [Status::FAILED, Status::DISCARDED])
            ->where('completed_at < ?', $before)
            ->order('job_id ASC')
            ->limit(self::PURGE_BATCH_SIZE);
        $jobIds = $connection->fetchCol($select);
        if ($jobIds === []) {
            return 0;
        }

        return $connection->delete(
            $this->getTableName(),
            ['job_id IN (?)' => $jobIds]
        );
    }

    private function markFinished(
        int $jobId,
        string $lockToken,
        string $status,
        ?string $category = null,
        ?string $message = null
    ): void {
        $this->updateOwnedJob(
            $jobId,
            $lockToken,
            [
                'active_key' => null,
                'status' => $status,
                'next_attempt_at' => null,
                'locked_at' => null,
                'lock_token' => null,
                'last_error_category' => $category,
                'last_error_message' => $message,
                'completed_at' => $this->dateTime->gmtDate()
            ]
        );
    }

    private function updateOwnedJob(int $jobId, string $lockToken, array $data): void
    {
        $data['updated_at'] = $this->dateTime->gmtDate();
        $affectedRows = $this->getConnection()->update(
            $this->getTableName(),
            $data,
            [
                'job_id = ?' => $jobId,
                'lock_token = ?' => $lockToken
            ]
        );
        if ($affectedRows !== 1) {
            throw new RuntimeException('The image optimization job is no longer owned by this process.');
        }
    }

    private function getRetryTime(int $delaySeconds): string
    {
        return $this->dateTime->gmtDate(
            null,
            $this->dateTime->gmtTimestamp() + $delaySeconds
        );
    }

    private function deferProviderJobsUntil(
        string $providerCode,
        string $nextAttemptAt,
        string $message
    ): int {
        return $this->getConnection()->update(
            $this->getTableName(),
            [
                'status' => Status::RETRY,
                'next_attempt_at' => $nextAttemptAt,
                'last_error_category' => 'monthly_quota',
                'last_error_message' => $message,
                'updated_at' => $this->dateTime->gmtDate()
            ],
            [
                'provider_code = ?' => $providerCode,
                'status IN (?)' => [Status::PENDING, Status::RETRY],
                '(next_attempt_at IS NULL OR next_attempt_at < ?)' => $nextAttemptAt
            ]
        );
    }

    private function getNextCalendarMonth(): string
    {
        $currentDate = (new DateTimeImmutable('@' . $this->dateTime->gmtTimestamp()))
            ->setTimezone(new DateTimeZone('UTC'));

        return $currentDate
            ->modify('first day of next month')
            ->setTime(0, 5)
            ->format('Y-m-d H:i:s');
    }

    private function getActiveKey(string $relativePath, string $contentHash): string
    {
        return hash('sha256', $relativePath . "\0" . $contentHash);
    }

    private function getConnection(): AdapterInterface
    {
        return $this->resourceConnection->getConnection();
    }

    private function getTableName(): string
    {
        return $this->resourceConnection->getTableName(self::TABLE_NAME);
    }
}
