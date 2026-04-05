<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;
use App\Service\EmbeddingClientInterface;

final class RagService
{
    private const int TOP_K = 20;

    public function __construct(
        private readonly Connection $connection,
        private readonly EmbeddingClientInterface $embeddings,
        private readonly CacheService $cache,
    ) {}

    /**
     * Find the TOP-20 most relevant rows for a question.
     *
     * @return array<int, array{data: array<string, mixed>, score: float}>
     */
    public function query(string $question, ?string $team = null): array
    {
        $cacheKey = 'rag:' . md5($question . '|' . ($team ?? ''));

        $cached = $this->cache->getRagResult($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        $vector    = $this->embeddings->embedOne($question);
        $vectorStr = '[' . implode(',', $vector) . ']';

        $sql = <<<SQL
            SELECT r.data,
                   1 - (r.vector <=> :vector::vector) AS score
            FROM media_rows r
            JOIN media_files f ON f.id = r.file_id
            WHERE r.vector IS NOT NULL
              AND f.status = 'active'
              AND (:team::text IS NULL OR f.team = :team)
            ORDER BY r.vector <=> :vector::vector
            LIMIT :limit
        SQL;

        $rawRows = $this->connection->fetchAllAssociative($sql, [
            'vector' => $vectorStr,
            'team'   => $team,
            'limit'  => self::TOP_K,
        ]);

        $result = array_map(static function (array $row): array {
            return [
                'data'  => is_string($row['data']) ? json_decode($row['data'], true) : $row['data'],
                'score' => round((float) $row['score'], 4),
            ];
        }, $rawRows);

        $this->cache->setRagResult($cacheKey, $result);

        return $result;
    }
}
