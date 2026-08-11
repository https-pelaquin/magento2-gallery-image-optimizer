<?php
/**
 *  Copyright © Bruno Pelaquin. All rights reserved.
 *
 *  https://github.com/https-pelaquin
 *  https://www.linkedin.com/in/bruno-pelaquin/
 */

declare(strict_types=1);

namespace Pelaquin\GalleryImageOptimizer\Model\Exception;

use Exception;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;

class ImageOptimizerException extends LocalizedException
{
    public const CATEGORY_CONFIGURATION = 'configuration';
    public const CATEGORY_UNSUPPORTED = 'unsupported_format';
    public const CATEGORY_AUTHENTICATION = 'authentication';
    public const CATEGORY_RATE_LIMIT = 'rate_limit';
    public const CATEGORY_REJECTED = 'rejected';
    public const CATEGORY_UNAVAILABLE = 'unavailable';
    public const CATEGORY_INVALID_RESPONSE = 'invalid_response';
    public const CATEGORY_FILE = 'file';
    public const CATEGORY_QUEUE = 'queue';
    public const CATEGORY_STALE = 'stale_file';
    public const CATEGORY_LIMIT = 'limit_exceeded';

    public function __construct(
        Phrase $phrase,
        private readonly string $category,
        private readonly string $providerCode = '',
        private readonly array $logContext = [],
        ?Exception $cause = null
    ) {
        parent::__construct($phrase, $cause);
    }

    public function getCategory(): string
    {
        return $this->category;
    }

    public function getProviderCode(): string
    {
        return $this->providerCode;
    }

    public function getLogContext(): array
    {
        return $this->logContext;
    }
}
