<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Console\Command;

use InvalidArgumentException;
use Pelaquin\GalleryImageOptimizer\Model\MediaEnqueuer;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

class EnqueueMediaCommand extends Command
{
        private const OPTION_PATH = 'path';
        private const OPTION_LIMIT = 'limit';
        private const OPTION_INCLUDE_GENERATED = 'include-generated';

        public function __construct(
                private readonly MediaEnqueuer $mediaEnqueuer
        ) {
                parent::__construct();
        }

        protected function configure(): void
        {
                $this->setName('image-optimizer:media:enqueue');
                $this->setDescription('Schedule existing pub/media images for asynchronous optimization.');
                $this->addOption(
                        self::OPTION_PATH,
                        null,
                        InputOption::VALUE_REQUIRED,
                        'Relative directory inside pub/media.',
                        ''
                );
                $this->addOption(
                        self::OPTION_LIMIT,
                        null,
                        InputOption::VALUE_REQUIRED,
                        'Maximum number of new jobs. Use 0 to fill the configured queue.',
                        '0'
                );
                $this->addOption(
                        self::OPTION_INCLUDE_GENERATED,
                        null,
                        InputOption::VALUE_NONE,
                        'Include generated cache, thumbnail, CAPTCHA, import and temporary directories.'
                );
                parent::configure();
        }

        protected function execute(InputInterface $input, OutputInterface $output): int
        {
                $limit = filter_var($input->getOption(self::OPTION_LIMIT), FILTER_VALIDATE_INT);
                if ($limit === false || $limit < 0) {
                        $output->writeln('<error>The --limit option must be zero or a positive integer.</error>');

                        return Command::INVALID;
                }

                try {
                        $result = $this->mediaEnqueuer->enqueue(
                                (string)$input->getOption(self::OPTION_PATH),
                                $limit,
                                (bool)$input->getOption(self::OPTION_INCLUDE_GENERATED)
                        );
                } catch (InvalidArgumentException $exception) {
                        $output->writeln(
                                '<error>' . OutputFormatter::escape($exception->getMessage()) . '</error>'
                        );

                        return Command::INVALID;
                } catch (Throwable) {
                        $output->writeln('<error>The media scan failed.</error>');

                        return Command::FAILURE;
                }

                $output->writeln(
                        sprintf(
                                '<info>Visited %d file(s), found %d eligible image(s), and created %d job(s).</info>',
                                $result->getVisitedFiles(),
                                $result->getEligibleImages(),
                                $result->getQueuedImages()
                        )
                );
                $output->writeln(
                        sprintf(
                                'Already scheduled or optimized: %d; rejected: %d; failures: %d.',
                                $result->getKnownImages(),
                                $result->getRejectedImages(),
                                $result->getFailedImages()
                        )
                );

                foreach ($result->getMessages() as $message) {
                        $output->writeln('<comment>' . OutputFormatter::escape($message) . '</comment>');
                }

                if ($result->isQueueFull()) {
                        $output->writeln(
                                '<comment>The configured queue is full. '
                                . 'Run the command again after cron processes jobs.</comment>'
                        );
                }

                return $result->getFailedImages() > 0 ? Command::FAILURE : Command::SUCCESS;
        }
}
