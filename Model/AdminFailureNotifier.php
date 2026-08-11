<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Model;

use Pelaquin\GalleryImageOptimizer\Model\Exception\ImageOptimizerException;
use Pelaquin\GalleryImageOptimizer\Model\Provider\Pool;
use Magento\AdminNotification\Model\Inbox;
use Magento\Framework\Escaper;
use Throwable;

class AdminFailureNotifier
{
    public function __construct(
        private readonly Inbox $inbox,
        private readonly Escaper $escaper,
        private readonly Pool $providerPool
    ) {
    }

    public function notify(array $job, ImageOptimizerException $exception): void
    {
        $fileName = $this->escaper->escapeHtml(basename((string)$job['file_path']));
        $providerLabel = $this->escaper->escapeHtml(
            $this->getProviderLabel((string)$job['provider_code'])
        );
        $errorMessage = $this->escaper->escapeHtml($exception->getMessage());

        $this->inbox->addNotice(
            (string)__('Image optimization failed'),
            (string)__(
                'The image "%1" could not be optimized by %2 after the scheduled attempts: %3',
                $fileName,
                $providerLabel,
                $errorMessage
            )
        );
    }

    private function getProviderLabel(string $providerCode): string
    {
        try {
            return (string)$this->providerPool->get($providerCode)->getLabel();
        } catch (Throwable) {
            return $providerCode !== '' ? $providerCode : (string)__('the selected provider');
        }
    }
}
