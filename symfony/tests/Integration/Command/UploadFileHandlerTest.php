<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Application\Command\UploadFile\DuplicateFileException;
use App\Application\Command\UploadFile\UploadFileCommand;
use App\Application\Command\UploadFile\UploadFileHandler;
use App\Entity\MediaFile;
use App\Enum\MediaFileStatus;
use App\Message\FileUploadedMessage;
use App\Repository\MediaFileRepository;
use App\Service\CacheService;
use App\Tests\Support\FakeS3Client;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

#[CoversClass(UploadFileHandler::class)]
final class UploadFileHandlerTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private FakeS3Client $s3;
    private MessageBusInterface $bus;
    private string $tmpFile;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em  = static::getContainer()->get(EntityManagerInterface::class);
        $this->s3  = new FakeS3Client();
        $this->bus = $this->createStub(MessageBusInterface::class);
        $this->bus->method('dispatch')->willReturn(new Envelope(new \stdClass()));

        $this->tmpFile = tempnam(sys_get_temp_dir(), 'upload_test_');
        file_put_contents($this->tmpFile, 'fake content');

        $this->truncate();
    }

    protected function tearDown(): void
    {
        $this->truncate();
        if (file_exists($this->tmpFile)) {
            unlink($this->tmpFile);
        }
        parent::tearDown();
    }

    private function truncate(): void
    {
        $this->em->createQuery('DELETE FROM App\Entity\MediaRow r')->execute();
        $this->em->createQuery('DELETE FROM App\Entity\MediaFile f')->execute();
        $this->em->clear();
    }

    private function makeHandler(): UploadFileHandler
    {
        return new UploadFileHandler(
            $this->em,
            static::getContainer()->get(MediaFileRepository::class),
            $this->s3,
            $this->bus,
            $this->createStub(CacheService::class),
            s3Bucket: 'test-bucket',
            s3Prefix: 'docs',
        );
    }

    private function makeCommand(string $name = 'plan.xlsx', ?string $team = null): UploadFileCommand
    {
        return new UploadFileCommand(
            filePath:     $this->tmpFile,
            originalName: $name,
            mimeType:     'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            team:         $team,
        );
    }

    // --- happy path ---

    public function testUploadCreatesMediaFileAndReturnsId(): void
    {
        $id = ($this->makeHandler())($this->makeCommand());

        $file = $this->em->find(MediaFile::class, $id);
        self::assertNotNull($file);
        self::assertSame('plan.xlsx', $file->getName());
    }

    public function testUploadSetsInitialStatusQueued(): void
    {
        $id = ($this->makeHandler())($this->makeCommand());

        $file = $this->em->find(MediaFile::class, $id);
        self::assertSame(MediaFileStatus::QUEUED, $file->getStatus());
    }

    public function testUploadDispatchesFileUploadedMessage(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())
            ->method('dispatch')
            ->with(self::isInstanceOf(FileUploadedMessage::class))
            ->willReturn(new Envelope(new \stdClass()));

        $handler = new UploadFileHandler(
            $this->em,
            static::getContainer()->get(MediaFileRepository::class),
            $this->s3,
            $bus,
            $this->createStub(CacheService::class),
            s3Bucket: 'test-bucket',
            s3Prefix: 'docs',
        );

        ($handler)($this->makeCommand());
    }

    public function testUploadWithTeamSavesTeam(): void
    {
        $id = ($this->makeHandler())($this->makeCommand(team: 'Growth'));

        $file = $this->em->find(MediaFile::class, $id);
        self::assertSame('Growth', $file->getTeam());
    }

    // --- error path ---

    public function testUploadDuplicateActiveFileThrowsDuplicateFileException(): void
    {
        ($this->makeHandler())($this->makeCommand());

        // сделать файл ACTIVE чтобы isRetryable() = false
        $md5  = md5_file($this->tmpFile);
        $file = static::getContainer()->get(MediaFileRepository::class)->findByMd5($md5);
        $file->markAsActive(10, 0);
        $this->em->flush();
        $this->em->clear();

        $this->expectException(DuplicateFileException::class);

        ($this->makeHandler())($this->makeCommand());
    }

    // --- edge cases ---

    public function testDuplicateRetryableFileReplacesOldRecord(): void
    {
        $firstId = ($this->makeHandler())($this->makeCommand());

        // файл остаётся в FAILED (retryable)
        $md5  = md5_file($this->tmpFile);
        $file = static::getContainer()->get(MediaFileRepository::class)->findByMd5($md5);
        $file->markAsFailed();
        $this->em->flush();
        $this->em->clear();

        $secondId = ($this->makeHandler())($this->makeCommand());

        self::assertNotSame($firstId, $secondId);
        self::assertNull($this->em->find(MediaFile::class, $firstId));
    }

    public function testUploadWithoutTeamSavesNull(): void
    {
        $id = ($this->makeHandler())($this->makeCommand(team: null));

        $file = $this->em->find(MediaFile::class, $id);
        self::assertNull($file->getTeam());
    }
}
