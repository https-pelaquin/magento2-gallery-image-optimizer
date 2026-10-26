<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Test\Unit\Ui\Component;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponent\Processor;
use Magento\Ui\Component\Action;
use Pelaquin\GalleryImageOptimizer\Ui\Component\MassAction;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class MassActionTest extends TestCase
{
    public function testExposesRunActionWithPermission(): void
    {
        $configuration = $this->prepareMassAction(true)->getConfiguration();

        self::assertSame(['run'], array_column($configuration['actions'] ?? [], 'type'));
    }

    public function testHidesRunActionWithoutPermission(): void
    {
        $configuration = $this->prepareMassAction(false)->getConfiguration();

        self::assertSame([], $configuration['actions'] ?? []);
    }

    private function prepareMassAction(bool $isAllowed): MassAction
    {
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')
            ->with('Pelaquin_GalleryImageOptimizer::jobs_run')
            ->willReturn($isAllowed);
        $context = $this->createMock(ContextInterface::class);
        // AbstractComponent::prepare() registra o componente no processor do contexto.
        $context->method('getProcessor')->willReturn($this->createMock(Processor::class));
        $runAction = new Action($context, [], ['config' => ['type' => 'run', 'label' => 'Run now']]);

        $massAction = new MassAction($authorization, $context, ['run' => $runAction]);
        $massAction->prepare();

        return $massAction;
    }
}
