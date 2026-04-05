<?php

declare(strict_types=1);

namespace App\Tests\Integration\MessageHandler;

use App\Entity\MediaFile;
use App\Enum\MediaFileStatus;
use App\Message\FileUploadedMessage;
use App\MessageHandler\FileUploadedHandler;
use App\Service\CacheService;
use App\Service\ExcelParser;
use App\Tests\Support\FakeS3Client;
use Aws\S3\S3Client;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

final class FileUploadedHandlerTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->truncate();
    }

    protected function tearDown(): void
    {
        $this->truncate();
        parent::tearDown();
    }

    // --- helpers ---

    private function truncate(): void
    {
        $this->em->createQuery('DELETE FROM App\Entity\MediaRow r')->execute();
        $this->em->createQuery('DELETE FROM App\Entity\MediaFile f')->execute();
        $this->em->clear();
    }

    private function createFile(string $name = 'test.xlsx'): MediaFile
    {
        $file = new MediaFile($name, "docs/{$name}", md5($name));
        $this->em->persist($file);
        $this->em->flush();

        return $file;
    }

    private function makeHandler(FakeS3Client $s3): FileUploadedHandler
    {
        return new FileUploadedHandler(
            em:       $this->em,
            s3:       $s3,
            parser:   new ExcelParser(),
            bus:      $this->mockBus(),
            cache:    $this->createStub(CacheService::class),
            logger:   new NullLogger(),
            s3Bucket: 'test-bucket',
        );
    }

    private function mockBus(): MessageBusInterface
    {
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturn(new Envelope(new \stdClass()));

        return $bus;
    }

    private function mockS3(string $fixturePath): FakeS3Client
    {
        $s3 = new FakeS3Client();
        $s3->willCopyFileOnGetObject($fixturePath);

        return $s3;
    }

    private function mockS3Failing(): FakeS3Client
    {
        $s3 = new FakeS3Client();
        $s3->willThrowOnGetObject(new \RuntimeException('S3 unavailable'));

        return $s3;
    }

    private function rowCount(MediaFile $file): int
    {
        return (int) $this->em->createQuery(
            'SELECT COUNT(r) FROM App\Entity\MediaRow r WHERE r.file = :file'
        )->setParameter('file', $file)->getSingleScalarResult();
    }

    private function fixture(string $name): string
    {
        return __DIR__ . '/../../Fixtures/' . $name;
    }

    // --- tests ---

    public function testSuccessfulProcessingMarksFileActive(): void
    {
        $file = $this->createFile();

        $this->makeHandler($this->mockS3($this->fixture('normal.xlsx')))(new FileUploadedMessage($file->getId()));

        $this->em->refresh($file);

        self::assertSame(MediaFileStatus::ACTIVE, $file->getStatus());
        self::assertSame(10, $file->getRowsCount());
        self::assertSame(10, $file->getSuccessRowsCount());
        self::assertSame(0, $file->getFailedRowsCount());
        self::assertSame(10, $this->rowCount($file));
    }

    public function testXlsFormatProcessedCorrectly(): void
    {
        $file = $this->createFile('test.xls');

        $this->makeHandler($this->mockS3($this->fixture('normal.xls')))(new FileUploadedMessage($file->getId()));

        $this->em->refresh($file);

        self::assertSame(MediaFileStatus::ACTIVE, $file->getStatus());
        self::assertSame(10, $file->getRowsCount());
    }

    public function testEmptyRowsAreSkipped(): void
    {
        $file = $this->createFile();

        $this->makeHandler($this->mockS3($this->fixture('edge_cases.xlsx')))(new FileUploadedMessage($file->getId()));

        $this->em->refresh($file);

        self::assertSame(MediaFileStatus::ACTIVE, $file->getStatus());
        self::assertSame(7, $file->getSuccessRowsCount());
        self::assertSame(7, $this->rowCount($file));
    }

    public function testFileWithOnlyHeadersMarkedFailed(): void
    {
        $file = $this->createFile();

        $this->makeHandler($this->mockS3($this->fixture('headers_only.xlsx')))(new FileUploadedMessage($file->getId()));

        $this->em->refresh($file);

        self::assertSame(MediaFileStatus::FAILED, $file->getStatus());
        self::assertSame(0, $this->rowCount($file));
    }

    public function testFileWithAllEmptyRowsMarkedFailed(): void
    {
        $file = $this->createFile();

        $this->makeHandler($this->mockS3($this->fixture('empty_rows_only.xlsx')))(new FileUploadedMessage($file->getId()));

        $this->em->refresh($file);

        self::assertSame(MediaFileStatus::FAILED, $file->getStatus());
    }

    public function testS3FailureMarksFileFailed(): void
    {
        $file = $this->createFile();

        $this->makeHandler($this->mockS3Failing())(new FileUploadedMessage($file->getId()));

        $this->em->refresh($file);

        self::assertSame(MediaFileStatus::FAILED, $file->getStatus());
        self::assertSame(0, $this->rowCount($file));
    }

    public function testReprocessingDeletesOldRows(): void
    {
        $file = $this->createFile();

        // первая обработка — 10 строк
        $this->makeHandler($this->mockS3($this->fixture('normal.xlsx')))(new FileUploadedMessage($file->getId()));

        // имитируем retry
        $file->markAsQueued();
        $this->em->flush();

        // вторая обработка — файл с заголовками, 0 строк
        $this->makeHandler($this->mockS3($this->fixture('headers_only.xlsx')))(new FileUploadedMessage($file->getId()));

        self::assertSame(0, $this->rowCount($file));
    }

    public function testFileNotFoundIsHandledGracefully(): void
    {
        // несуществующий ID — handler должен просто залогировать и выйти без исключения
        $this->expectNotToPerformAssertions();

        $this->makeHandler(new FakeS3Client())(new FileUploadedMessage(999999));
    }

    public function testColumnsAreSavedOnFile(): void
    {
        $file = $this->createFile();

        $this->makeHandler($this->mockS3($this->fixture('normal.xlsx')))(new FileUploadedMessage($file->getId()));

        $this->em->refresh($file);

        self::assertSame(
            ['Канал', 'Площадка', 'Формат', 'Бюджет', 'Показы', 'Клики'],
            $file->getColumns(),
        );
    }
}
