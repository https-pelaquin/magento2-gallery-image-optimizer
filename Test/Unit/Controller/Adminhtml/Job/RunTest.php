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
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Message\ManagerInterface;
use Pelaquin\GalleryImageOptimizer\Controller\Adminhtml\Job\Run;
use Pelaquin\GalleryImageOptimizer\Model\Config;
use Pelaquin\GalleryImageOptimizer\Model\JobRepository;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[AllowMockObjectsWithoutExpectations]
class RunTest extends TestCase
{
    private RequestInterface&MockObject $request;
    private ManagerInterface&MockObject $messageManager;
    private Redirect&MockObject $redirect;
    private JobRepository&MockObject $jobRepository;
    private LoggerInterface&MockObject $logger;
    private Context&MockObject $context;

    protected function setUp(): void
    {
        $this->request = $this->createMock(RequestInterface::class);
        $this->messageManager = $this->createMock(ManagerInterface::class);
        $this->redirect = $this->createMock(Redirect::class);
        // O with() faz qualquer redirect para outro caminho falhar o teste.
        $this->redirect->method('setPath')->with('*/*/index')->willReturnSelf();
        $redirectFactory = $this->createMock(RedirectFactory::class);
        $redirectFactory->method('create')->willReturn($this->redirect);

        $this->context = $this->createMock(Context::class);
        $this->context->method('getRequest')->willReturn($this->request);
        $this->context->method('getMessageManager')->willReturn($this->messageManager);
        $this->context->method('getResultRedirectFactory')->willReturn($redirectFactory);

        $this->jobRepository = $this->createMock(JobRepository::class);
        $this->logger = $this->createMock(LoggerInterface::class);
    }

    public function testRunsSingleJobAndReportsTotals(): void
    {
        $this->request->method('getParam')->with('id')->willReturn('12');
        $this->jobRepository->expects(self::once())->method('expedite')->with([12])->willReturn(0);
        $this->jobRepository->expects(self::once())->method('reopenFailed')->with([12])->willReturn(1);
        $this->messageManager->expects(self::once())
            ->method('addSuccessMessage')
            ->with(self::callback(static fn ($message): bool => (string)$message
                === '0 job(s) moved to the front of the queue and 1 failed job(s) reopened for the next cron run.'));
        $this->messageManager->expects(self::never())->method('addWarningMessage');

        self::assertSame($this->redirect, $this->createController()->execute());
    }

    #[DataProvider('invalidIdProvider')]
    public function testRejectsInvalidId(mixed $id): void
    {
        $this->request->method('getParam')->with('id')->willReturn($id);
        $this->jobRepository->expects(self::never())->method('expedite');
        $this->jobRepository->expects(self::never())->method('reopenFailed');
        $this->messageManager->expects(self::once())
            ->method('addErrorMessage')
            ->with(self::callback(static fn ($message): bool => (string)$message === 'Select at least one job.'));

        $this->createController()->execute();
    }

    public static function invalidIdProvider(): array
    {
        return [
            'missing' => [null],
            'empty' => [''],
            'text' => ['abc'],
            'zero' => ['0'],
            'negative' => ['-3'],
            'mixed' => ['5abc']
        ];
    }

    public function testRefusesWhenModuleIsDisabled(): void
    {
        $this->request->method('getParam')->with('id')->willReturn('12');
        $this->jobRepository->expects(self::never())->method('expedite');
        $this->jobRepository->expects(self::never())->method('reopenFailed');
        $this->messageManager->expects(self::once())
            ->method('addErrorMessage')
            ->with(self::callback(static fn ($message): bool => (string)$message
                === 'The Image Optimizer is disabled. Enable it before running jobs.'));

        $this->createController(false)->execute();
    }

    public function testWarnsAboutSkippedJob(): void
    {
        $this->request->method('getParam')->with('id')->willReturn('12');
        $this->jobRepository->method('expedite')->willReturn(0);
        $this->jobRepository->method('reopenFailed')->willReturn(0);
        $this->messageManager->expects(self::never())->method('addSuccessMessage');
        $this->messageManager->expects(self::once())
            ->method('addWarningMessage')
            ->with(self::callback(static fn ($message): bool => (string)$message
                === '1 job(s) were skipped because their status cannot be run.'));

        $this->createController()->execute();
    }

    public function testHidesUnexpectedErrorAndLogsIt(): void
    {
        $this->request->method('getParam')->with('id')->willReturn('12');
        $this->jobRepository->method('expedite')
            ->willThrowException(new RuntimeException('SQLSTATE[HY000]: connection lost'));
        $this->logger->expects(self::once())->method('critical');
        $this->messageManager->expects(self::once())
            ->method('addErrorMessage')
            ->with(self::callback(static fn ($message): bool => (string)$message
                === 'The jobs could not be scheduled to run.'));

        $this->createController()->execute();
    }

    private function createController(bool $enabled = true): Run
    {
        $config = $this->createMock(Config::class);
        $config->method('isEnabled')->willReturn($enabled);

        return new Run($this->context, $this->jobRepository, $config, $this->logger);
    }
}
