<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Application\Command\ArchiveFile\ArchiveFileCommand;
use App\Application\Command\ArchiveFile\ArchiveFileHandler;
use App\Entity\MediaFile;
use App\Enum\MediaFileStatus;
use App\Service\CacheService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[CoversClass(ArchiveFileHandler::class)]
final class ArchiveFileHandlerTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private ArchiveFileHandler $handler;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em      = static::getContainer()->get(EntityManagerInterface::class);
        $this->handler = new ArchiveFileHandler(
            $this->em,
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

    private function createFile(): MediaFile
    {
        $file = new MediaFile('plan.xlsx', 'docs/plan.xlsx', md5(uniqid()));
        $file->markAsActive(10, 0);
        $this->em->persist($file);
        $this->em->flush();

        return $file;
    }

    // --- happy path ---

    public function testArchiveSetsStatusArchived(): void
    {
        $file = $this->createFile();

        ($this->handler)(new ArchiveFileCommand($file->getId()));

        $this->em->refresh($file);
        self::assertSame(MediaFileStatus::ARCHIVED, $file->getStatus());
    }

    // --- error path ---

    public function testArchiveThrowsWhenFileNotFound(): void
    {
        $this->expectException(\DomainException::class);

        ($this->handler)(new ArchiveFileCommand(999999));
    }
}
