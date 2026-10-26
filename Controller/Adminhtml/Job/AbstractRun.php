<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Controller\Adminhtml\Job;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Pelaquin\GalleryImageOptimizer\Model\Config;
use Pelaquin\GalleryImageOptimizer\Model\JobRepository;
use Psr\Log\LoggerInterface;
use Throwable;

abstract class AbstractRun extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Pelaquin_GalleryImageOptimizer::jobs_run';

    public function __construct(
        Context $context,
        private readonly JobRepository $jobRepository,
        private readonly Config $config,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        $redirect = $this->resultRedirectFactory->create()->setPath('*/*/index');

        // Com o módulo desligado, o cron descartaria todos os jobs antecipados.
        if (!$this->config->isEnabled(null)) {
            $this->messageManager->addErrorMessage(
                __('The Image Optimizer is disabled. Enable it before running jobs.')
            );

            return $redirect;
        }

        $jobIds = [];
        try {
            $jobIds = $this->getJobIds();
            if ($jobIds === []) {
                $this->messageManager->addErrorMessage(__('Select at least one job.'));

                return $redirect;
            }

            $expeditedJobs = $this->jobRepository->expedite($jobIds);
            $reopenedJobs = $this->jobRepository->reopenFailed($jobIds);
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());

            return $redirect;
        } catch (Throwable $exception) {
            $this->logger->critical(
                'Image optimization jobs could not be scheduled to run from the Admin.',
                ['exception' => $exception, 'job_count' => count($jobIds)]
            );
            $this->messageManager->addErrorMessage(__('The jobs could not be scheduled to run.'));

            return $redirect;
        }

        if ($expeditedJobs + $reopenedJobs > 0) {
            $this->messageManager->addSuccessMessage(
                __(
                    '%1 job(s) moved to the front of the queue and %2 failed job(s) reopened for the next cron run.',
                    $expeditedJobs,
                    $reopenedJobs
                )
            );
        }

        $skippedJobs = count($jobIds) - $expeditedJobs - $reopenedJobs;
        if ($skippedJobs > 0) {
            $this->messageManager->addWarningMessage(
                __('%1 job(s) were skipped because their status cannot be run.', $skippedJobs)
            );
        }

        return $redirect;
    }

    /**
     * @return int[]
     * @throws LocalizedException
     */
    abstract protected function getJobIds(): array;
}
