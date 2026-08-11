<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Console\Command;

use Pelaquin\GalleryImageOptimizer\Cron\ProcessOptimizationJobs;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class ProcessJobsCommand extends Command
{
    public function __construct(
        private readonly ProcessOptimizationJobs $processOptimizationJobs
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('image-optimizer:jobs:process');
        $this->setDescription('Process pending Image Optimizer jobs.');
        parent::configure();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $result = $this->processOptimizationJobs->execute();
        if (!$result->isLockAcquired()) {
            $output->writeln('<comment>Image Optimizer processing is already running.</comment>');

            return Command::FAILURE;
        }

        if ($result->hasFailed()) {
            $output->writeln('<error>Image Optimizer processing failed. Check the module log.</error>');

            return Command::FAILURE;
        }

        $output->writeln(
            sprintf(
                '<info>Image Optimizer processed %d job(s) and removed %d retained job(s).</info>',
                $result->getProcessedJobs(),
                $result->getPurgedJobs()
            )
        );

        return Command::SUCCESS;
    }
}
