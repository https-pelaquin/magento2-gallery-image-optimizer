<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Test\Unit\Controller\Adminhtml\Job;

use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\View\Result\Redirect;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\View\Element\UiComponent\DataProvider\CollectionFactory;
use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;
use Magento\Ui\Component\MassAction\Filter;
use Pelaquin\GalleryImageOptimizer\Controller\Adminhtml\Job\MassRun;
use Pelaquin\GalleryImageOptimizer\Model\Config;
use Pelaquin\GalleryImageOptimizer\Model\JobRepository;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class MassRunTest extends TestCase
{
    private ManagerInterface&MockObject $messageManager;
    private JobRepository&MockObject $jobRepository;
    private Filter&MockObject $filter;
    private SearchResult&MockObject $collection;
    private Context&MockObject $context;

    protected function setUp(): void
    {
        $this->messageManager = $this->createMock(ManagerInterface::class);
        $redirect = $this->createMock(Redirect::class);
        $redirect->method('setPath')->willReturnSelf();
        $redirectFactory = $this->createMock(RedirectFactory::class);
        $redirectFactory->method('create')->willReturn($redirect);

        $this->context = $this->createMock(Context::class);
        $this->context->method('getMessageManager')->willReturn($this->messageManager);
        $this->context->method('getResultRedirectFactory')->willReturn($redirectFactory);

        $this->jobRepository = $this->createMock(JobRepository::class);
        $this->filter = $this->createMock(Filter::class);
        $this->collection = $this->createMock(SearchResult::class);
    }

    public function testRunsFilteredSelectionAndReportsSkippedJobs(): void
    {
        $this->filter->method('getCollection')->with($this->collection)->willReturn($this->collection);
        $this->collection->method('getAllIds')->willReturn(['3', '5', '8']);
        $this->jobRepository->expects(self::once())->method('expedite')->with([3, 5, 8])->willReturn(2);
        $this->jobRepository->expects(self::once())->method('reopenFailed')->with([3, 5, 8])->willReturn(0);
        $this->messageManager->expects(self::once())
            ->method('addSuccessMessage')
            ->with(self::callback(static fn ($message): bool => (string)$message
                === '2 job(s) moved to the front of the queue and 0 failed job(s) reopened for the next cron run.'));
        $this->messageManager->expects(self::once())
            ->method('addWarningMessage')
            ->with(self::callback(static fn ($message): bool => (string)$message
                === '1 job(s) were skipped because their status cannot be run.'));

        $this->createController()->execute();
    }

    public function testReportsEmptySelection(): void
    {
        $this->filter->method('getCollection')
            ->willThrowException(new LocalizedException(__('An item needs to be selected. Select and try again.')));
        $this->jobRepository->expects(self::never())->method('expedite');
        $this->messageManager->expects(self::once())
            ->method('addErrorMessage')
            ->with(self::callback(static fn ($message): bool => (string)$message
                === 'An item needs to be selected. Select and try again.'));

        $this->createController()->execute();
    }

    public function testRefusesWhenModuleIsDisabled(): void
    {
        $this->filter->expects(self::never())->method('getCollection');
        $this->jobRepository->expects(self::never())->method('expedite');
        $this->messageManager->expects(self::once())
            ->method('addErrorMessage')
            ->with(self::callback(static fn ($message): bool => (string)$message
                === 'The Image Optimizer is disabled. Enable it before running jobs.'));

        $this->createController(false)->execute();
    }

    private function createController(bool $enabled = true): MassRun
    {
        $config = $this->createMock(Config::class);
        $config->method('isEnabled')->willReturn($enabled);
        $collectionFactory = $this->createMock(CollectionFactory::class);
        $collectionFactory->method('getReport')
            ->with('bp_gallery_image_optimizer_job_listing_data_source')
            ->willReturn($this->collection);

        return new MassRun(
            $this->context,
            $this->jobRepository,
            $config,
            $this->createMock(LoggerInterface::class),
            $this->filter,
            $collectionFactory
        );
    }
}
