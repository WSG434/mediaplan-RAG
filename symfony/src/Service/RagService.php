<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;

final class RagService implements RagServiceInterface
{
    private const int TOP_K = 20;

    public function __construct(
        private readonly Connection $connection,
        private readonly EmbeddingClientInterface $embeddings,
        private readonly CacheService $cache,
    ) {}

    /**
     * Find the TOP-20 most relevant rows for a question.
     * $fileIds takes priority over $teams. Empty arrays = no filter (all).
     *
     * @param  string[]  $teams
     * @param  int[]     $fileIds
     * @return array<int, array{data: array<string, mixed>, score: float, team: string|null}>
     */
    public function query(string $question, array $teams = [], array $fileIds = []): array
    {
        $teamsSorted = $teams;
        sort($teamsSorted);
        $fileIdsSorted = $fileIds;
        sort($fileIdsSorted);
        $cacheKey = 'rag:' . md5($question . '|' . implode(',', $teamsSorted) . '|' . implode(',', $fileIdsSorted));

        $cached = $this->cache->getRagResult($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        $vector    = $this->embeddings->embedOne($question);
        $vectorStr = '[' . implode(',', $vector) . ']';

        [$sql, $params] = $this->buildQuery($vectorStr, $teams, $fileIds);

        $rawRows = $this->connection->fetchAllAssociative($sql, $params);

        $result = array_map(static function (array $row): array {
            return [
                'data'      => is_string($row['data']) ? json_decode($row['data'], true) : $row['data'],
                'score'     => round((float) $row['score'], 4),
                'project'   => $row['project'] ?? null,
                'file_id'   => (int) $row['file_id'],
                'file_name' => $row['file_name'] ?? null,
            ];
        }, $rawRows);

        $this->cache->setRagResult($cacheKey, $result);

        return $result;
    }

    /**
     * @param  string[]  $teams
     * @param  int[]     $fileIds
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildQuery(string $vectorStr, array $teams, array $fileIds): array
    {
        $params    = ['vector' => $vectorStr, 'limit' => self::TOP_K];
        $condition = '';

        if (!empty($fileIds)) {
            $placeholders = [];
            foreach (array_values($fileIds) as $i => $id) {
                $key            = "fid{$i}";
                $params[$key]   = (int) $id;
                $placeholders[] = ":{$key}";
            }
            $condition = 'AND r.file_id IN (' . implode(', ', $placeholders) . ')';
        } elseif (!empty($teams)) {
            $placeholders = [];
            foreach (array_values($teams) as $i => $team) {
                $key            = "proj{$i}";
                $params[$key]   = $team;
                $placeholders[] = ":{$key}";
            }
            $condition = 'AND f.project IN (' . implode(', ', $placeholders) . ')';
        }

        $sql = <<<SQL
            SELECT r.data,
                   f.id   AS file_id,
                   f.name AS file_name,
                   f.project,
                   1 - (r.vector <=> :vector::vector) AS score
            FROM media_rows r
            JOIN media_files f ON f.id = r.file_id
            WHERE r.vector IS NOT NULL
              AND f.status = 'active'
              {$condition}
            ORDER BY r.vector <=> :vector::vector
            LIMIT :limit
        SQL;

        return [$sql, $params];
    }
}
