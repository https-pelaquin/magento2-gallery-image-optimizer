<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Controller\Adminhtml\Job;

use Magento\Backend\App\Action\Context;
use Magento\Framework\View\Element\UiComponent\DataProvider\CollectionFactory;
use Magento\Ui\Component\MassAction\Filter;
use Pelaquin\GalleryImageOptimizer\Model\Config;
use Pelaquin\GalleryImageOptimizer\Model\JobRepository;
use Psr\Log\LoggerInterface;

class MassRun extends AbstractRun
{
    private const DATA_SOURCE = 'bp_gallery_image_optimizer_job_listing_data_source';

    public function __construct(
        Context $context,
        JobRepository $jobRepository,
        Config $config,
        LoggerInterface $logger,
        private readonly Filter $filter,
        private readonly CollectionFactory $collectionFactory
    ) {
        parent::__construct($context, $jobRepository, $config, $logger);
    }

    protected function getJobIds(): array
    {
        $collection = $this->filter->getCollection($this->collectionFactory->getReport(self::DATA_SOURCE));

        return array_map('intval', $collection->getAllIds());
    }
}
