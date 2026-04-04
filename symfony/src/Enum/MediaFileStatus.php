<?php

declare(strict_types=1);

namespace App\Enum;

enum MediaFileStatus: string
{
    case QUEUED     = 'queued';
    case PROCESSING = 'processing';
    case ACTIVE     = 'active';
    case ARCHIVED   = 'archived';
    case FAILED     = 'failed';

    public function isRetryable(): bool
    {
        return $this === self::FAILED;
    }
}
