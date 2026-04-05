<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Application\Command\DeleteFile\DeleteFileCommand;
use App\Application\Command\DeleteFile\DeleteFileHandler;
use App\Entity\MediaFile;
use App\Entity\MediaRow;
use App\Service\CacheService;
use App\Tests\Support\FakeS3Client;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[CoversClass(DeleteFileHandler::class)]
final class DeleteFileHandlerTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private FakeS3Client $s3;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->s3 = new FakeS3Client();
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

    private function makeHandler(): DeleteFileHandler
    {
        return new DeleteFileHandler(
            $this->em,
            $this->s3,
            $this->createStub(CacheService::class),
            s3Bucket: 'test-bucket',
        );
    }

    private function createFile(): MediaFile
    {
        $file = new MediaFile('plan.xlsx', 'docs/plan.xlsx', md5(uniqid()));
        $this->em->persist($file);
        $this->em->flush();

        return $file;
    }

    private function rowCount(int $fileId): int
    {
        return (int) $this->em->createQuery(
            'SELECT COUNT(r) FROM App\Entity\MediaRow r WHERE IDENTITY(r.file) = :fileId'
        )->setParameter('fileId', $fileId)->getSingleScalarResult();
    }

    // --- happy path ---

    public function testDeleteRemovesFileFromDatabase(): void
    {
        $file = $this->createFile();
        $id   = $file->getId();

        ($this->makeHandler())(new DeleteFileCommand($id));

        self::assertNull($this->em->find(MediaFile::class, $id));
    }

    public function testDeleteRemovesAssociatedRows(): void
    {
        $file   = $this->createFile();
        $fileId = $file->getId();
        for ($i = 0; $i < 10; $i++) {
            $this->em->persist(new MediaRow($file, ['col' => $i]));
        }
        $this->em->flush();

        ($this->makeHandler())(new DeleteFileCommand($fileId));

        self::assertSame(0, $this->rowCount($fileId));
    }

    public function testDeleteCallsS3DeleteObject(): void
    {
        $file = $this->createFile();

        ($this->makeHandler())(new DeleteFileCommand($file->getId()));

        self::assertTrue($this->s3->wasDeleteObjectCalled());
        self::assertSame($file->getS3Key(), $this->s3->getDeletedKey());
    }

    // --- error path ---

    public function testDeleteThrowsWhenFileNotFound(): void
    {
        $this->expectException(\DomainException::class);

        ($this->makeHandler())(new DeleteFileCommand(999999));
    }

    // --- edge cases ---

    public function testDeleteFileWithNoRowsSucceeds(): void
    {
        $file = $this->createFile();
        $id   = $file->getId();

        ($this->makeHandler())(new DeleteFileCommand($id));

        self::assertNull($this->em->find(MediaFile::class, $id));
    }
}
