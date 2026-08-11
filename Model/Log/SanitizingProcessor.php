<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Model\Log;

use Monolog\LogRecord;
use Throwable;

class SanitizingProcessor
{
        private const MAXIMUM_VALUE_LENGTH = 1000;
        private const SENSITIVE_KEYS = [
                'authorization',
                'api_key',
                'password',
                'secret',
                'token'
        ];

        public function __invoke(LogRecord $record): LogRecord
        {
                return $record->with(
                        context: $this->sanitizeArray($record->context),
                        extra: $this->sanitizeArray($record->extra)
                );
        }

        private function sanitizeArray(array $values): array
        {
                $sanitized = [];
                foreach ($values as $key => $value) {
                        $sanitized[$key] = $this->sanitizeValue(
                                $value,
                                is_string($key) ? $key : null
                        );
                }

                return $sanitized;
        }

        private function sanitizeValue(mixed $value, ?string $key = null): mixed
        {
                if ($key !== null && $this->isSensitiveKey($key)) {
                        return '[redacted]';
                }

                if ($value instanceof Throwable) {
                        return [
                                'class' => $value::class,
                                'message' => $this->sanitizeString($value->getMessage())
                        ];
                }

                if (is_array($value)) {
                        return $this->sanitizeArray($value);
                }

                if (is_string($value)) {
                        return $this->sanitizeString($value);
                }

                return is_scalar($value) || $value === null ? $value : get_debug_type($value);
        }

        private function isSensitiveKey(string $key): bool
        {
                $normalizedKey = strtolower(str_replace('-', '_', $key));
                foreach (self::SENSITIVE_KEYS as $sensitiveKey) {
                        if (str_contains($normalizedKey, $sensitiveKey)) {
                                return true;
                        }
                }

                return false;
        }

        private function sanitizeString(string $value): string
        {
                $value = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value) ?? '';

                return mb_substr($value, 0, self::MAXIMUM_VALUE_LENGTH);
        }
}
