<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\MediaFile;
use App\Entity\MediaRow;
use App\Enum\MediaFileStatus;
use App\Service\CacheService;
use App\Service\EmbeddingClientInterface;
use App\Service\RagService;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[CoversClass(RagService::class)]
final class RagServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private Connection $connection;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em         = static::getContainer()->get(EntityManagerInterface::class);
        $this->connection = static::getContainer()->get(Connection::class);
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

    private function createActiveFile(string $name = 'test.xlsx', ?string $team = null): MediaFile
    {
        $file = new MediaFile($name, "docs/{$name}", md5($name), $team);
        $file->markAsActive(1, 0);
        $this->em->persist($file);
        $this->em->flush();

        return $file;
    }

    private function createRowWithVector(MediaFile $file, array $data, float $vectorValue): MediaRow
    {
        $row = new MediaRow($file, $data);
        $row->setVector(array_fill(0, 1536, $vectorValue));
        $this->em->persist($row);
        $this->em->flush();

        return $row;
    }

    private function makeService(EmbeddingClientInterface $embeddings, ?CacheService $cache = null): RagService
    {
        return new RagService(
            $this->connection,
            $embeddings,
            $cache ?? $this->noopCache(),
        );
    }

    private function mockEmbeddings(float $vectorValue = 0.1): EmbeddingClientInterface
    {
        $mock = $this->createStub(EmbeddingClientInterface::class);
        $mock->method('embedOne')->willReturn(array_fill(0, 1536, $vectorValue));

        return $mock;
    }

    private function noopCache(): CacheService
    {
        $cache = $this->createStub(CacheService::class);
        $cache->method('getRagResult')->willReturn(null);

        return $cache;
    }

    // --- tests ---

    public function testReturnsRowsFromActiveFile(): void
    {
        $file = $this->createActiveFile();
        $this->createRowWithVector($file, ['channel' => 'TikTok', 'cpm' => 43], 0.1);

        $results = $this->makeService($this->mockEmbeddings())->query('best CPM');

        self::assertCount(1, $results);
        self::assertArrayHasKey('data', $results[0]);
        self::assertArrayHasKey('score', $results[0]);
        self::assertSame('TikTok', $results[0]['data']['channel']);
    }

    public function testIgnoresArchivedFiles(): void
    {
        $file = $this->createActiveFile();
        $this->createRowWithVector($file, ['channel' => 'TikTok'], 0.1);

        $file->archive();
        $this->em->flush();

        $results = $this->makeService($this->mockEmbeddings())->query('best channel');

        self::assertCount(0, $results);
    }

    public function testIgnoresRowsWithoutVectors(): void
    {
        $file = $this->createActiveFile();

        $row = new MediaRow($file, ['channel' => 'TikTok']);
        $this->em->persist($row);
        $this->em->flush();

        $results = $this->makeService($this->mockEmbeddings())->query('best channel');

        self::assertCount(0, $results);
    }

    public function testFiltersSingleTeam(): void
    {
        $digital = $this->createActiveFile('digital.xlsx', 'Digital');
        $offline = $this->createActiveFile('offline.xlsx', 'Offline');

        $this->createRowWithVector($digital, ['channel' => 'TikTok'], 0.1);
        $this->createRowWithVector($offline, ['channel' => 'Billboard'], 0.1);

        $results = $this->makeService($this->mockEmbeddings())->query('channel', ['Digital']);

        self::assertCount(1, $results);
        self::assertSame('TikTok', $results[0]['data']['channel']);
    }

    public function testFiltersMultipleTeams(): void
    {
        $digital = $this->createActiveFile('digital.xlsx', 'Digital');
        $offline = $this->createActiveFile('offline.xlsx', 'Offline');
        $brand   = $this->createActiveFile('brand.xlsx', 'Brand');

        $this->createRowWithVector($digital, ['channel' => 'TikTok'], 0.1);
        $this->createRowWithVector($offline, ['channel' => 'Billboard'], 0.1);
        $this->createRowWithVector($brand, ['channel' => 'Blog'], 0.1);

        $results = $this->makeService($this->mockEmbeddings())->query('channel', ['Digital', 'Brand']);

        self::assertCount(2, $results);
        $channels = array_column(array_column($results, 'data'), 'channel');
        self::assertContains('TikTok', $channels);
        self::assertContains('Blog', $channels);
    }

    public function testEmptyTeamsReturnsAllActiveFiles(): void
    {
        $digital = $this->createActiveFile('digital.xlsx', 'Digital');
        $offline = $this->createActiveFile('offline.xlsx', 'Offline');

        $this->createRowWithVector($digital, ['channel' => 'TikTok'], 0.1);
        $this->createRowWithVector($offline, ['channel' => 'Billboard'], 0.1);

        $results = $this->makeService($this->mockEmbeddings())->query('channel', []);

        self::assertCount(2, $results);
    }

    public function testReturnsCachedResult(): void
    {
        $cached = [['data' => ['channel' => 'cached'], 'score' => 0.99]];

        $cache = $this->createStub(CacheService::class);
        $cache->method('getRagResult')->willReturn($cached);

        $embeddings = $this->createMock(EmbeddingClientInterface::class);
        $embeddings->expects($this->never())->method('embedOne');

        $results = $this->makeService($embeddings, $cache)->query('anything');

        self::assertSame($cached, $results);
    }

    public function testLimitIsMaxTwenty(): void
    {
        $file = $this->createActiveFile();
        for ($i = 0; $i < 25; $i++) {
            $this->createRowWithVector($file, ['channel' => "ch{$i}"], 0.1);
        }

        $results = $this->makeService($this->mockEmbeddings())->query('channel');

        self::assertCount(20, $results);
    }
}
