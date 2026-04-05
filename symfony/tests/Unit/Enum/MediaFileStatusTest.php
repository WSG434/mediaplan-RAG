<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\MediaFileStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(MediaFileStatus::class)]
final class MediaFileStatusTest extends TestCase
{
    // --- happy path ---

    public function testOnlyFailedStatusIsRetryable(): void
    {
        self::assertTrue(MediaFileStatus::FAILED->isRetryable());
    }

    // --- error path ---

    #[DataProvider('nonRetryableStatuses')]
    public function testOtherStatusesAreNotRetryable(MediaFileStatus $status): void
    {
        self::assertFalse($status->isRetryable());
    }

    /** @return array<string, array{MediaFileStatus}> */
    public static function nonRetryableStatuses(): array
    {
        return [
            'queued'     => [MediaFileStatus::QUEUED],
            'processing' => [MediaFileStatus::PROCESSING],
            'active'     => [MediaFileStatus::ACTIVE],
            'archived'   => [MediaFileStatus::ARCHIVED],
        ];
    }
}
