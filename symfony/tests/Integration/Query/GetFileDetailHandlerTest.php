<?php

declare(strict_types=1);

namespace App\Tests\Integration\Query;

use App\Application\Query\GetFileDetail\GetFileDetailHandler;
use App\Application\Query\GetFileDetail\GetFileDetailQuery;
use App\Entity\MediaFile;
use App\Entity\MediaRow;
use App\Enum\MediaFileStatus;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[CoversClass(GetFileDetailHandler::class)]
final class GetFileDetailHandlerTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private GetFileDetailHandler $handler;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em      = static::getContainer()->get(EntityManagerInterface::class);
        $this->handler = static::getContainer()->get(GetFileDetailHandler::class);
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

    private function createFile(string $name = 'plan.xlsx', ?string $team = 'Growth'): MediaFile
    {
        $file = new MediaFile($name, "docs/{$name}", md5($name . uniqid()));
        $file->setColumns(['Канал', 'Бюджет']);
        $file->markAsActive(0, 0);
        $this->em->persist($file);
        $this->em->flush();

        return $file;
    }

    private function addRows(MediaFile $file, int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            $this->em->persist(new MediaRow($file, ['Канал' => "Канал {$i}", 'Бюджет' => $i * 1000]));
        }
        $this->em->flush();
    }

    // --- happy path ---

    public function testReturnsCorrectFileMetadata(): void
    {
        $file = $this->createFile();

        $dto = ($this->handler)(new GetFileDetailQuery($file->getId()));

        self::assertSame($file->getId(), $dto->id);
        self::assertSame('plan.xlsx', $dto->name);
        self::assertSame(MediaFileStatus::FAILED->value, $dto->status);
        self::assertSame(['Канал', 'Бюджет'], $dto->columns);
    }

    public function testReturnsRowsWithPagination(): void
    {
        $file = $this->createFile();
        $this->addRows($file, 15);

        $dto = ($this->handler)(new GetFileDetailQuery($file->getId(), page: 1, limit: 10));

        self::assertCount(10, $dto->rows);
        self::assertSame(1, $dto->page);
        self::assertSame(10, $dto->limit);
    }

    public function testSecondPageReturnsCorrectOffset(): void
    {
        $file = $this->createFile();
        $this->addRows($file, 15);

        $dto = ($this->handler)(new GetFileDetailQuery($file->getId(), page: 2, limit: 10));

        self::assertCount(5, $dto->rows);
    }

    // --- error path ---

    public function testThrowsWhenFileNotFound(): void
    {
        $this->expectException(\DomainException::class);

        ($this->handler)(new GetFileDetailQuery(999999));
    }

    // --- edge cases ---

    public function testEmptyFileReturnsEmptyRows(): void
    {
        $file = $this->createFile();

        $dto = ($this->handler)(new GetFileDetailQuery($file->getId()));

        self::assertSame([], $dto->rows);
    }

    public function testLimitIsClampedTo200(): void
    {
        $file = $this->createFile();
        $this->addRows($file, 10);

        $dto = ($this->handler)(new GetFileDetailQuery($file->getId(), page: 1, limit: 500));

        self::assertSame(200, $dto->limit);
    }

    public function testPageBeyondLastReturnsEmptyRows(): void
    {
        $file = $this->createFile();
        $this->addRows($file, 5);

        $dto = ($this->handler)(new GetFileDetailQuery($file->getId(), page: 99, limit: 10));

        self::assertSame([], $dto->rows);
    }
}
