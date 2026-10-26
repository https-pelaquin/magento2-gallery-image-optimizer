<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * Existe apenas para a coleção da grid; a escrita continua centralizada em JobRepository.
 */
class Job extends AbstractDb
{
    protected function _construct(): void
    {
        $this->_init('bp_gallery_image_optimizer_job', 'job_id');
    }
}
