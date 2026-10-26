<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Test\Unit\Ui\Component\Listing\Column;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Pelaquin\GalleryImageOptimizer\Model\Job\Status;
use Pelaquin\GalleryImageOptimizer\Ui\Component\Listing\Column\JobActions;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class JobActionsTest extends TestCase
{
    public function testAddsRunActionOnlyToRunnableStatuses(): void
    {
        $items = $this->createColumn(true)->prepareDataSource($this->createDataSource())['data']['items'];

        foreach ([0, 1, 2] as $index) {
            self::assertArrayHasKey('actions', $items[$index]);
        }
        foreach ([3, 4, 5, 6, 7] as $index) {
            self::assertArrayNotHasKey('actions', $items[$index]);
        }

        $action = $items[2]['actions']['run'];
        self::assertSame('image_optimizer/job/run/id/3', $action['href']);
        self::assertSame('Run now', (string)$action['label']);
        self::assertTrue($action['post']);
        self::assertArrayHasKey('title', $action['confirm']);
        self::assertArrayHasKey('message', $action['confirm']);
    }

    public function testOmitsActionsWithoutRunPermission(): void
    {
        $items = $this->createColumn(false)->prepareDataSource($this->createDataSource())['data']['items'];

        foreach ($items as $item) {
            self::assertArrayNotHasKey('actions', $item);
        }
    }

    public function testKeepsDataSourceWithoutItems(): void
    {
        self::assertSame(['data' => []], $this->createColumn(true)->prepareDataSource(['data' => []]));
    }

    private function createColumn(bool $isAllowed): JobActions
    {
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')
            ->with('Pelaquin_GalleryImageOptimizer::jobs_run')
            ->willReturn($isAllowed);
        $urlBuilder = $this->createMock(UrlInterface::class);
        $urlBuilder->method('getUrl')
            ->willReturnCallback(static fn (string $route, array $params): string => $route . '/id/' . $params['id']);

        return new JobActions(
            $this->createMock(ContextInterface::class),
            $this->createMock(UiComponentFactory::class),
            $urlBuilder,
            $authorization,
            [],
            ['name' => 'actions']
        );
    }

    private function createDataSource(): array
    {
        return [
            'data' => [
                'items' => [
                    ['job_id' => '1', 'status' => Status::PENDING],
                    ['job_id' => '2', 'status' => Status::RETRY],
                    ['job_id' => '3', 'status' => Status::FAILED],
                    ['job_id' => '4', 'status' => Status::PROCESSING],
                    ['job_id' => '5', 'status' => Status::PREPARED],
                    ['job_id' => '6', 'status' => Status::SYNC_PENDING],
                    ['job_id' => '7', 'status' => Status::COMPLETED],
                    ['job_id' => '8', 'status' => Status::DISCARDED]
                ]
            ]
        ];
    }
}
