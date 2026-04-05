<?php

declare(strict_types=1);

namespace App\Tests\Integration\MessageHandler;

use App\Entity\MediaFile;
use App\Entity\MediaRow;
use App\Message\EmbedFileMessage;
use App\MessageHandler\EmbedFileHandler;
use App\Service\EmbeddingClientInterface;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[CoversClass(EmbedFileHandler::class)]
final class EmbedFileHandlerTest extends KernelTestCase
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

    private function createFileWithRows(int $count, string $name = 'test.xlsx'): MediaFile
    {
        $file = new MediaFile($name, "docs/{$name}", md5($name));
        $file->markAsActive($count, 0);
        $this->em->persist($file);

        for ($i = 0; $i < $count; $i++) {
            $this->em->persist(new MediaRow($file, ['channel' => "ch{$i}", 'budget' => $i * 100]));
        }

        $this->em->flush();

        return $file;
    }

    private function makeHandler(EmbeddingClientInterface $embeddings): EmbedFileHandler
    {
        return new EmbedFileHandler($this->em, $embeddings, new NullLogger());
    }

    private function mockEmbeddings(): EmbeddingClientInterface
    {
        $stub = $this->createStub(EmbeddingClientInterface::class);
        $stub->method('embedBatch')->willReturnCallback(
            static fn (array $texts) => array_map(static fn () => self::fakeVector(), $texts),
        );

        return $stub;
    }

    private function vectorCount(MediaFile $file): int
    {
        return (int) $this->em->createQuery(
            'SELECT COUNT(r) FROM App\Entity\MediaRow r WHERE r.file = :file AND r.vector IS NOT NULL'
        )->setParameter('file', $file)->getSingleScalarResult();
    }

    /** @return float[] */
    private static function fakeVector(): array
    {
        return array_fill(0, 1536, 0.1);
    }

    // --- tests ---

    public function testVectorsAreSavedForAllRows(): void
    {
        $file = $this->createFileWithRows(5);

        $this->makeHandler($this->mockEmbeddings())(new EmbedFileMessage($file->getId()));

        self::assertSame(5, $this->vectorCount($file));
    }

    public function testSkipsRowsWithExistingVectors(): void
    {
        $file = $this->createFileWithRows(3);

        // Проставляем вектор одной строке вручную
        $row = $this->em->createQuery(
            'SELECT r FROM App\Entity\MediaRow r WHERE r.file = :file ORDER BY r.id'
        )->setParameter('file', $file)->setMaxResults(1)->getSingleResult();
        $row->setVector(self::fakeVector());
        $this->em->flush();

        $embeddings = $this->createMock(EmbeddingClientInterface::class);
        $embeddings->expects($this->once())
            ->method('embedBatch')
            ->with($this->countOf(2))
            ->willReturnCallback(static fn (array $texts) => array_map(static fn () => self::fakeVector(), $texts));

        $this->makeHandler($embeddings)(new EmbedFileMessage($file->getId()));

        self::assertSame(3, $this->vectorCount($file));
    }

    public function testVectorsAreSavedAcrossMultipleBatches(): void
    {
        $file = $this->createFileWithRows(45);

        $this->makeHandler($this->mockEmbeddings())(new EmbedFileMessage($file->getId()));

        self::assertSame(45, $this->vectorCount($file));
    }

    public function testFileNotFoundHandledGracefully(): void
    {
        $this->expectNotToPerformAssertions();

        $embeddings = $this->createStub(EmbeddingClientInterface::class);
        $this->makeHandler($embeddings)(new EmbedFileMessage(999999));
    }
}
