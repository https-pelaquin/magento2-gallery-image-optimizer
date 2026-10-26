<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Controller\Adminhtml\Job;

class Run extends AbstractRun
{
    protected function getJobIds(): array
    {
        $jobId = filter_var(
            $this->getRequest()->getParam('id'),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        return $jobId === false ? [] : [$jobId];
    }
}
