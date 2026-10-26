<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Test\Unit\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\DuplicateException;
use Magento\Framework\DB\Select;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Pelaquin\GalleryImageOptimizer\Model\Job\Status;
use Pelaquin\GalleryImageOptimizer\Model\JobRepository;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class JobRepositoryTest extends TestCase
{
    private const TABLE = 'bp_gallery_image_optimizer_job';
    private const NOW = '2026-10-26 12:00:00';

    private AdapterInterface&MockObject $connection;
    private JobRepository $repository;

    protected function setUp(): void
    {
        $this->connection = $this->createMock(AdapterInterface::class);
        $resourceConnection = $this->createMock(ResourceConnection::class);
        $resourceConnection->method('getConnection')->willReturn($this->connection);
        $resourceConnection->method('getTableName')->willReturnArgument(0);
        $dateTime = $this->createMock(DateTime::class);
        $dateTime->method('gmtDate')->willReturn(self::NOW);

        $this->repository = new JobRepository($resourceConnection, $dateTime);
    }

    public function testExpediteIgnoresEmptyList(): void
    {
        $this->connection->expects(self::never())->method('update');

        self::assertSame(0, $this->repository->expedite([]));
    }

    public function testExpeditePrioritizesOnlyWaitingJobs(): void
    {
        $this->connection->expects(self::once())
            ->method('update')
            ->with(
                self::TABLE,
                ['next_attempt_at' => null, 'updated_at' => self::NOW],
                ['job_id IN (?)' => [4, 7], 'status IN (?)' => [Status::PENDING, Status::RETRY]]
            )
            ->willReturn(1);

        self::assertSame(1, $this->repository->expedite([4, 7]));
    }

    public function testReopenFailedIgnoresEmptyList(): void
    {
        $this->connection->expects(self::never())->method('select');

        self::assertSame(0, $this->repository->reopenFailed([]));
    }

    public function testReopenFailedRestoresActiveJobAndCountsOnlyUpdatedRows(): void
    {
        $this->mockFailedJobs([
            ['job_id' => '3', 'file_path' => 'catalog/product/a.jpg', 'content_hash' => 'hash-a'],
            ['job_id' => '5', 'file_path' => 'catalog/product/b.jpg', 'content_hash' => 'hash-b']
        ]);
        $updates = [];
        $this->connection->method('update')
            ->willReturnCallback(static function (string $table, array $data, array $where) use (&$updates): int {
                $updates[] = ['data' => $data, 'where' => $where];

                // O job 5 foi reivindicado pelo cron entre a listagem e o clique.
                return $where['job_id = ?'] === 3 ? 1 : 0;
            });

        self::assertSame(1, $this->repository->reopenFailed([3, 5]));
        self::assertSame(['job_id = ?' => 3, 'status = ?' => Status::FAILED], $updates[0]['where']);
        self::assertSame(
            [
                'active_key' => hash('sha256', "catalog/product/a.jpg\0hash-a"),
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
                'updated_at' => self::NOW
            ],
            $updates[0]['data']
        );
    }

    public function testReopenFailedSkipsJobWithActiveDuplicate(): void
    {
        $this->mockFailedJobs([
            ['job_id' => '3', 'file_path' => 'a.jpg', 'content_hash' => 'hash-a'],
            ['job_id' => '5', 'file_path' => 'b.jpg', 'content_hash' => 'hash-b']
        ]);
        $this->connection->method('update')
            ->willReturnCallback(static function (string $table, array $data, array $where): int {
                if ($where['job_id = ?'] === 3) {
                    throw new DuplicateException('Duplicate entry for BP_GALLERY_IMAGE_OPTIMIZER_JOB_ACTIVE_KEY');
                }

                return 1;
            });

        self::assertSame(1, $this->repository->reopenFailed([3, 5]));
    }

    private function mockFailedJobs(array $rows): void
    {
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $this->connection->method('select')->willReturn($select);
        $this->connection->method('fetchAll')->with($select)->willReturn($rows);
    }
}
