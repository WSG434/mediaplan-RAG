<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Application\Command\RetryFile\RetryFileCommand;
use App\Application\Command\RetryFile\RetryFileHandler;
use App\Entity\MediaFile;
use App\Enum\MediaFileStatus;
use App\Message\FileUploadedMessage;
use App\Repository\MediaFileRepository;
use App\Service\CacheService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

#[CoversClass(RetryFileHandler::class)]
final class RetryFileHandlerTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private RetryFileHandler $handler;
    private MessageBusInterface $bus;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em  = static::getContainer()->get(EntityManagerInterface::class);
        $this->bus = $this->createStub(MessageBusInterface::class);
        $this->bus->method('dispatch')->willReturn(new Envelope(new \stdClass()));
        $this->handler = new RetryFileHandler(
            $this->em,
            static::getContainer()->get(MediaFileRepository::class),
            $this->bus,
            $this->createStub(CacheService::class),
        );
        $this->truncate();
    }

    protected function tearDown(): void
    {
        $this->truncate();
        parent::tearDown();
    }

    private function truncate(): void
    {
        $this->em->createQuery('DELETE FROM App\Entity\MediaRow r')->execute();
        $this->em->createQuery('DELETE FROM App\Entity\MediaFile f')->execute();
        $this->em->clear();
    }

    private function createFileWithStatus(MediaFileStatus $status): MediaFile
    {
        $file = new MediaFile('plan.xlsx', 'docs/plan.xlsx', md5(uniqid()));
        $this->em->persist($file);
        $this->em->flush();

        match ($status) {
            MediaFileStatus::FAILED     => $file->markAsFailed(),
            MediaFileStatus::ACTIVE     => $file->markAsActive(10, 0),
            MediaFileStatus::ARCHIVED   => $file->archive(),
            MediaFileStatus::PROCESSING => $file->markAsProcessing(),
            default                     => null,
        };

        $this->em->flush();

        return $file;
    }

    // --- happy path ---

    public function testRetryFailedFileSetsStatusQueued(): void
    {
        $file = $this->createFileWithStatus(MediaFileStatus::FAILED);

        ($this->handler)(new RetryFileCommand($file->getId()));

        $this->em->refresh($file);
        self::assertSame(MediaFileStatus::QUEUED, $file->getStatus());
    }

    public function testRetryDispatchesFileUploadedMessage(): void
    {
        $file = $this->createFileWithStatus(MediaFileStatus::FAILED);

        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())
            ->method('dispatch')
            ->with(self::isInstanceOf(FileUploadedMessage::class))
            ->willReturn(new Envelope(new \stdClass()));

        $handler = new RetryFileHandler(
            $this->em,
            static::getContainer()->get(MediaFileRepository::class),
            $bus,
            $this->createStub(CacheService::class),
        );

        ($handler)(new RetryFileCommand($file->getId()));
    }

    // --- error path ---

    public function testRetryThrowsWhenFileNotFound(): void
    {
        $this->expectException(\DomainException::class);

        ($this->handler)(new RetryFileCommand(999999));
    }

    #[DataProvider('nonRetryableStatuses')]
    public function testRetryNonRetryableStatusThrowsDomainException(MediaFileStatus $status): void
    {
        $file = $this->createFileWithStatus($status);

        $this->expectException(\DomainException::class);

        ($this->handler)(new RetryFileCommand($file->getId()));
    }

    /** @return array<string, array{MediaFileStatus}> */
    public static function nonRetryableStatuses(): array
    {
        return [
            'active'   => [MediaFileStatus::ACTIVE],
            'archived' => [MediaFileStatus::ARCHIVED],
        ];
    }
}
