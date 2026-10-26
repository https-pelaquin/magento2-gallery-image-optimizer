<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Ui\Component\Listing\Column;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;
use Pelaquin\GalleryImageOptimizer\Controller\Adminhtml\Job\AbstractRun;
use Pelaquin\GalleryImageOptimizer\Model\Job\Status;

class JobActions extends Column
{
    private const RUNNABLE_STATUSES = [Status::PENDING, Status::RETRY, Status::FAILED];

    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly UrlInterface $urlBuilder,
        private readonly AuthorizationInterface $authorization,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    public function prepareDataSource(array $dataSource): array
    {
        if (!isset($dataSource['data']['items'])
            || !$this->authorization->isAllowed(AbstractRun::ADMIN_RESOURCE)
        ) {
            return $dataSource;
        }

        $columnName = (string)$this->getData('name');
        foreach ($dataSource['data']['items'] as &$item) {
            if (!in_array($item['status'] ?? '', self::RUNNABLE_STATUSES, true)) {
                continue;
            }

            $item[$columnName]['run'] = [
                'href' => $this->urlBuilder->getUrl('image_optimizer/job/run', ['id' => $item['job_id']]),
                'label' => __('Run now'),
                'post' => true,
                'confirm' => [
                    'title' => __('Run job #%1', $item['job_id']),
                    'message' => __('The job will be processed on the next cron run.')
                ]
            ];
        }
        unset($item);

        return $dataSource;
    }
}
