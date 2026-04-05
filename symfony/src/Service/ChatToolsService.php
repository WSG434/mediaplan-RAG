<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\MediaFileRepository;

final class ChatToolsService
{
    public function __construct(
        private readonly RagService $rag,
        private readonly MediaFileRepository $fileRepo,
    ) {}

    /** @return array<int, array<string, mixed>> */
    public function getToolDefinitions(): array
    {
        return [
            [
                'type'     => 'function',
                'function' => [
                    'name'        => 'search_content',
                    'description' => 'Semantic search over media planning data. Use for questions about campaign metrics, budgets, reach, frequency, or any content inside files.',
                    'parameters'  => [
                        'type'       => 'object',
                        'properties' => [
                            'query'    => ['type' => 'string', 'description' => 'Search query in the user\'s original language'],
                            'teams'    => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Optional: filter to these team names'],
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
                    'description' => 'Returns metadata about uploaded files: count, names, teams, row counts, upload dates. Use for: "how many documents", "which files", "list files", "what teams have data".',
                    'parameters'  => [
                        'type'       => 'object',
                        'properties' => [
                            'team' => ['type' => 'string', 'description' => 'Optional: filter to a specific team'],
                        ],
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
    public function execute(string $toolName, array $args, array $requestTeams, array $requestFileIds): string
    {
        return match ($toolName) {
            'search_content'     => $this->executeSearchContent($args, $requestTeams, $requestFileIds),
            'get_files_metadata' => $this->executeGetFilesMetadata($args),
            default              => json_encode(['error' => "Unknown tool: {$toolName}"]),
        };
    }

    /** @param string[] $defaultTeams @param int[] $defaultFileIds */
    private function executeSearchContent(array $args, array $defaultTeams, array $defaultFileIds): string
    {
        $query = trim((string) ($args['query'] ?? ''));
        if ($query === '') {
            return json_encode(['error' => 'query is required', 'rows' => [], 'count' => 0]);
        }

        $teams   = isset($args['teams']) && is_array($args['teams']) && count($args['teams']) > 0
            ? array_values(array_map('strval', $args['teams']))
            : $defaultTeams;

        $fileIds = isset($args['file_ids']) && is_array($args['file_ids']) && count($args['file_ids']) > 0
            ? array_values(array_map('intval', $args['file_ids']))
            : $defaultFileIds;

        $rows = $this->rag->query($query, $teams, $fileIds);

        return json_encode(['rows' => $rows, 'count' => count($rows)]);
    }

    private function executeGetFilesMetadata(array $args): string
    {
        $team  = isset($args['team']) && $args['team'] !== '' ? (string) $args['team'] : null;
        $files = $this->fileRepo->findActiveWithStats($team);

        return json_encode(['total_files' => count($files), 'files' => $files]);
    }
}
