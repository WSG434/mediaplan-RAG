<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Repository\MediaFileRepositoryInterface;
use App\Service\AggregationServiceInterface;
use App\Service\ChatToolsService;
use App\Service\PiiMaskingService;
use App\Service\RagServiceInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ChatToolsServiceTest extends TestCase
{
    private ChatToolsService $service;

    private MockObject&RagServiceInterface $rag;
    private MockObject&AggregationServiceInterface $aggregation;
    private MockObject&MediaFileRepositoryInterface $fileRepo;

    protected function setUp(): void
    {
        $this->rag         = $this->createMock(RagServiceInterface::class);
        $this->aggregation = $this->createMock(AggregationServiceInterface::class);
        $this->fileRepo    = $this->createMock(MediaFileRepositoryInterface::class);

        $this->service = new ChatToolsService(
            $this->rag,
            $this->aggregation,
            $this->fileRepo,
            new PiiMaskingService(),
        );
    }

    // --- Tool definitions ---

    public function testGetToolDefinitionsReturnsThreeTools(): void
    {
        $tools = $this->service->getToolDefinitions();

        self::assertCount(3, $tools);
        self::assertSame('search_content',    $tools[0]['function']['name']);
        self::assertSame('get_files_metadata', $tools[1]['function']['name']);
        self::assertSame('aggregate_data',    $tools[2]['function']['name']);
    }

    // --- search_content ---

    public function testSearchContentDelegatesToRagService(): void
    {
        $rows = [['data' => ['Канал' => 'TV'], 'score' => 0.9, 'team' => 'alpha', 'file_id' => 1, 'file_name' => 'f.xlsx']];

        $this->rag->expects($this->once())
            ->method('query')
            ->with('digital budget', [], [])
            ->willReturn($rows);

        $result = json_decode($this->service->execute('search_content', ['query' => 'digital budget'], [], []), true);

        self::assertSame(1, $result['count']);
        self::assertCount(1, $result['rows']);
    }

    public function testSearchContentUsesRequestTeamsAsFallback(): void
    {
        $this->rag->expects($this->once())
            ->method('query')
            ->with('test', ['team1'], [])
            ->willReturn([]);

        $this->service->execute('search_content', ['query' => 'test'], ['team1'], []);
    }

    public function testSearchContentArgsTeamsOverrideRequestTeams(): void
    {
        $this->rag->expects($this->once())
            ->method('query')
            ->with('test', ['team2'], [])
            ->willReturn([]);

        $this->service->execute('search_content', ['query' => 'test', 'teams' => ['team2']], ['team1'], []);
    }

    public function testSearchContentReturnsErrorOnEmptyQuery(): void
    {
        $this->rag->expects($this->never())->method('query');

        $result = json_decode($this->service->execute('search_content', ['query' => ''], [], []), true);

        self::assertArrayHasKey('error', $result);
    }

    // --- get_files_metadata ---

    public function testGetFilesMetadataReturnsFileStats(): void
    {
        $stats = [
            ['id' => 1, 'name' => 'file.xlsx', 'team' => 'alpha', 'columns' => ['Бюджет'], 'rows_count' => 100, 'uploaded_at' => '2026-01-01T00:00:00+00:00'],
        ];

        $this->fileRepo->expects($this->once())
            ->method('findActiveWithStats')
            ->with(null)
            ->willReturn($stats);

        $result = json_decode($this->service->execute('get_files_metadata', [], [], []), true);

        self::assertSame(1, $result['total_files']);
        self::assertSame('file.xlsx', $result['files'][0]['name']);
    }

    public function testGetFilesMetadataPassesTeamFilter(): void
    {
        $this->fileRepo->expects($this->once())
            ->method('findActiveWithStats')
            ->with('alpha')
            ->willReturn([]);

        $this->service->execute('get_files_metadata', ['team' => 'alpha'], [], []);
    }

    public function testGetFilesMetadataMasksPiiInFileNames(): void
    {
        $this->fileRepo->method('findActiveWithStats')->willReturn([
            ['id' => 1, 'name' => 'user@corp.com_report.xlsx', 'team' => null, 'columns' => [], 'rows_count' => 10, 'uploaded_at' => '2026-01-01T00:00:00+00:00'],
        ]);

        $result = json_decode($this->service->execute('get_files_metadata', [], [], []), true);

        self::assertStringContainsString('[EMAIL]', $result['files'][0]['name']);
    }

    // --- aggregate_data ---

    public function testAggregateDataDelegatesToAggregationService(): void
    {
        $this->aggregation->expects($this->once())
            ->method('aggregate')
            ->with('Бюджет', 'SUM', 'team', [], [])
            ->willReturn([['group_label' => 'alpha', 'value' => '5000000', 'row_count' => '50']]);

        $result = json_decode($this->service->execute('aggregate_data', [
            'column'      => 'Бюджет',
            'aggregation' => 'SUM',
            'group_by'    => 'team',
        ], [], []), true);

        self::assertSame('Бюджет', $result['column']);
        self::assertSame('SUM', $result['aggregation']);
        self::assertCount(1, $result['results']);
    }

    public function testAggregateDataReturnsErrorOnEmptyColumn(): void
    {
        $this->aggregation->expects($this->never())->method('aggregate');

        $result = json_decode($this->service->execute('aggregate_data', ['column' => '', 'aggregation' => 'SUM'], [], []), true);

        self::assertArrayHasKey('error', $result);
    }

    public function testAggregateDataReturnsErrorOnInvalidAggregation(): void
    {
        $this->aggregation->method('aggregate')
            ->willThrowException(new \InvalidArgumentException('Invalid aggregation: INVALID'));

        $result = json_decode($this->service->execute('aggregate_data', ['column' => 'X', 'aggregation' => 'INVALID'], [], []), true);

        self::assertArrayHasKey('error', $result);
    }

    // --- unknown tool ---

    public function testUnknownToolReturnsError(): void
    {
        $result = json_decode($this->service->execute('nonexistent_tool', [], [], []), true);

        self::assertArrayHasKey('error', $result);
        self::assertStringContainsString('nonexistent_tool', $result['error']);
    }
}
