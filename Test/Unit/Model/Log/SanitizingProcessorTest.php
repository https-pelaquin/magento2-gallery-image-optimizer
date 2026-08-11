<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Test\Unit\Model\Log;

use DateTimeImmutable;
use Monolog\Level;
use Monolog\LogRecord;
use Pelaquin\GalleryImageOptimizer\Model\Log\SanitizingProcessor;
use RuntimeException;
use PHPUnit\Framework\TestCase;

class SanitizingProcessorTest extends TestCase
{
        public function testRemovesSecretsAndBinaryDataFromTheLogRecord(): void
        {
                $processor = new SanitizingProcessor();
                $record = $processor(new LogRecord(
                        new DateTimeImmutable(),
                        'image_optimizer',
                        Level::Error,
                        'Image optimization failed.',
                        [
                                'api_key' => 'secret-api-key',
                                'nested' => ['Authorization' => 'Basic secret'],
                                'body' => "image\0content\n",
                                'exception' => new RuntimeException("service\nfailed")
                        ]
                ));

                self::assertSame('[redacted]', $record->context['api_key']);
                self::assertSame('[redacted]', $record->context['nested']['Authorization']);
                self::assertSame('image content ', $record->context['body']);
                self::assertSame(RuntimeException::class, $record->context['exception']['class']);
                self::assertSame('service failed', $record->context['exception']['message']);
        }
}
