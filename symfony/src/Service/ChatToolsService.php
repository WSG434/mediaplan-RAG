<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\MediaFileRepositoryInterface;

final class ChatToolsService
{
    public function __construct(
        private readonly RagServiceInterface $rag,
        private readonly AggregationServiceInterface $aggregation,
        private readonly MediaFileRepositoryInterface $fileRepo,
        private readonly PiiMaskingService $pii,
    ) {}

    /** @return array<int, array<string, mixed>> */
    public function getToolDefinitions(): array
    {
        return [
            [
                'type'     => 'function',
                'function' => [
                    'name'        => 'search_content',
                    'description' => 'Semantic search over media planning data. Use for questions about specific campaigns, placements, creative details, or any content inside files.',
                    'parameters'  => [
                        'type'       => 'object',
                        'properties' => [
                            'query'    => ['type' => 'string', 'description' => 'Search query in the user\'s original language'],
                            'projects' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Optional: filter to these project names'],
                            'file_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Optional: filter to these file IDs'],
                        ],
                        'required'   => ['query'],
                    ],
                ],
            ],
            [
                'type'     => 'function',
                'function' => [
                    'name'        => 'get_files_metadata',
                    'description' => 'Returns metadata about uploaded files: count, names, teams, column names, row counts, upload dates. Use for: "how many documents", "which files", "list files", "what teams", "when was last upload". Also use this first if you need to discover column names before aggregating.',
                    'parameters'  => [
                        'type'       => 'object',
                        'properties' => [
                            'project' => ['type' => 'string', 'description' => 'Optional: filter to a specific project'],
                        ],
                    ],
                ],
            ],
            [
                'type'     => 'function',
                'function' => [
                    'name'        => 'aggregate_data',
                    'description' => 'Aggregate numeric values from file data. Use for: totals, averages, comparisons between teams/files, budget summaries, "how much", "compare teams", "by team". Column name must match file columns exactly (check get_files_metadata if unsure).',
                    'parameters'  => [
                        'type'       => 'object',
                        'properties' => [
                            'column'      => ['type' => 'string', 'description' => 'Exact column name from file data to aggregate'],
                            'aggregation' => ['type' => 'string', 'enum' => ['SUM', 'AVG', 'COUNT', 'MIN', 'MAX']],
                            'group_by'    => ['type' => 'string', 'enum' => ['project', 'file'], 'description' => 'Group results by project or by file'],
                            'projects'    => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Optional: filter to these projects'],
                            'file_ids'    => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Optional: filter to these file IDs'],
                        ],
                        'required'   => ['column', 'aggregation'],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @param string[]             $requestTeams
     * @param int[]                $requestFileIds
     */
    public function execute(string $toolName, array $args, array $requestProjects, array $requestFileIds): string
    {
        $result = match ($toolName) {
            'search_content'     => $this->executeSearchContent($args, $requestProjects, $requestFileIds),
            'get_files_metadata' => $this->executeGetFilesMetadata($args),
            'aggregate_data'     => $this->executeAggregateData($args, $requestProjects, $requestFileIds),
            default              => json_encode(['error' => "Unknown tool: {$toolName}"]),
        };

        return $this->pii->maskJson($result);
    }

    private function executeSearchContent(array $args, array $defaultProjects, array $defaultFileIds): string
    {
        $query = trim((string) ($args['query'] ?? ''));
        if ($query === '') {
            return json_encode(['error' => 'query is required', 'rows' => [], 'count' => 0]);
        }

        $projects = isset($args['projects']) && is_array($args['projects']) && count($args['projects']) > 0
            ? array_values(array_map('strval', $args['projects']))
            : $defaultProjects;

        $fileIds = isset($args['file_ids']) && is_array($args['file_ids']) && count($args['file_ids']) > 0
            ? array_values(array_map('intval', $args['file_ids']))
            : $defaultFileIds;

        $rows = $this->rag->query($query, $projects, $fileIds);

        return json_encode(['rows' => $rows, 'count' => count($rows)]);
    }

    private function executeGetFilesMetadata(array $args): string
    {
        $project = isset($args['project']) && $args['project'] !== '' ? (string) $args['project'] : null;
        $files   = $this->fileRepo->findActiveWithStats($project);

        return json_encode(['total_files' => count($files), 'files' => $files]);
    }

    private function executeAggregateData(array $args, array $defaultProjects, array $defaultFileIds): string
    {
        $column = trim((string) ($args['column'] ?? ''));
        if ($column === '') {
            return json_encode(['error' => 'column is required']);
        }

        $aggregation = strtoupper((string) ($args['aggregation'] ?? 'SUM'));
        $groupBy     = isset($args['group_by']) && $args['group_by'] !== '' ? (string) $args['group_by'] : null;

        $projects = isset($args['projects']) && is_array($args['projects']) && count($args['projects']) > 0
            ? array_values(array_map('strval', $args['projects']))
            : $defaultProjects;

        $fileIds = isset($args['file_ids']) && is_array($args['file_ids']) && count($args['file_ids']) > 0
            ? array_values(array_map('intval', $args['file_ids']))
            : $defaultFileIds;

        try {
            $results = $this->aggregation->aggregate($column, $aggregation, $groupBy, $projects, $fileIds);

            return json_encode([
                'column'      => $column,
                'aggregation' => $aggregation,
                'group_by'    => $groupBy,
                'results'     => $results,
            ]);
        } catch (\InvalidArgumentException $e) {
            return json_encode(['error' => $e->getMessage()]);
        }
    }
}
