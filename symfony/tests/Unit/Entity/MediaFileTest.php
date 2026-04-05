<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\MediaFile;
use App\Enum\MediaFileStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MediaFile::class)]
final class MediaFileTest extends TestCase
{
    private function makeFile(): MediaFile
    {
        return new MediaFile('test.xlsx', 'docs/test.xlsx', md5('test'));
    }

    // --- happy path ---

    public function testNewFileHasQueuedStatus(): void
    {
        self::assertSame(MediaFileStatus::QUEUED, $this->makeFile()->getStatus());
    }

    public function testMarkAsProcessingSetsStatus(): void
    {
        $file = $this->makeFile();
        $file->markAsProcessing();

        self::assertSame(MediaFileStatus::PROCESSING, $file->getStatus());
    }

    public function testMarkAsActiveWithRowsSetsStatusActive(): void
    {
        $file = $this->makeFile();
        $file->markAsActive(5, 0);

        self::assertSame(MediaFileStatus::ACTIVE, $file->getStatus());
        self::assertSame(5, $file->getRowsCount());
        self::assertSame(5, $file->getSuccessRowsCount());
        self::assertSame(0, $file->getFailedRowsCount());
    }

    public function testMarkAsActiveWithFailedRowsSetsReviewNeeded(): void
    {
        $file = $this->makeFile();
        $file->markAsActive(8, 2);

        self::assertTrue($file->isReviewNeeded());
    }

    public function testMarkAsActiveWithNoFailedRowsClearsReviewFlag(): void
    {
        $file = $this->makeFile();
        $file->markAsActive(5, 0);

        self::assertFalse($file->isReviewNeeded());
    }

    public function testMarkAsQueuedResetsRowCounts(): void
    {
        $file = $this->makeFile();
        $file->markAsActive(10, 0);
        $file->markAsQueued();

        self::assertNull($file->getRowsCount());
        self::assertNull($file->getSuccessRowsCount());
        self::assertNull($file->getFailedRowsCount());
        self::assertSame(MediaFileStatus::QUEUED, $file->getStatus());
    }

    public function testArchiveSetsStatusArchived(): void
    {
        $file = $this->makeFile();
        $file->archive();

        self::assertSame(MediaFileStatus::ARCHIVED, $file->getStatus());
    }

    public function testMarkAsFailedSetsStatus(): void
    {
        $file = $this->makeFile();
        $file->markAsFailed();

        self::assertSame(MediaFileStatus::FAILED, $file->getStatus());
    }

    public function testSetColumnsStoresColumns(): void
    {
        $file = $this->makeFile();
        $file->setColumns(['Канал', 'Бюджет']);

        self::assertSame(['Канал', 'Бюджет'], $file->getColumns());
    }

    // --- error path ---

    public function testMarkAsActiveWithZeroSuccessSetsStatusFailed(): void
    {
        $file = $this->makeFile();
        $file->markAsActive(0, 3);

        self::assertSame(MediaFileStatus::FAILED, $file->getStatus());
    }

    // --- edge cases ---

    public function testMarkAsActiveWithZeroSuccessAndZeroFailedSetsStatusFailed(): void
    {
        $file = $this->makeFile();
        $file->markAsActive(0, 0);

        self::assertSame(MediaFileStatus::FAILED, $file->getStatus());
        self::assertSame(0, $file->getRowsCount());
    }
}
