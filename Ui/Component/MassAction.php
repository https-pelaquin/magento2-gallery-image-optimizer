<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Ui\Component;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Ui\Component\MassAction as UiMassAction;
use Pelaquin\GalleryImageOptimizer\Controller\Adminhtml\Job\AbstractRun;

class MassAction extends UiMassAction
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        ContextInterface $context,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $components, $data);
    }

    public function prepare(): void
    {
        // O MassAction do core não lê ACL; actionDisable é a forma que ele usa para omitir a ação.
        if (!$this->authorization->isAllowed(AbstractRun::ADMIN_RESOURCE)) {
            foreach ($this->getChildComponents() as $actionComponent) {
                $actionComponent->setData(
                    'config',
                    array_replace($actionComponent->getConfiguration(), ['actionDisable' => true])
                );
            }
        }

        parent::prepare();
    }
}
