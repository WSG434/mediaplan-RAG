<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;

final class AggregationService implements AggregationServiceInterface
{
    private const array ALLOWED_AGGREGATIONS = ['SUM', 'AVG', 'COUNT', 'MIN', 'MAX'];

    public function __construct(
        private readonly Connection $connection,
    ) {}

    /**
     * Aggregate a numeric JSON column from media_rows.
     *
     * @param  string[]  $teams
     * @param  int[]     $fileIds
     * @return array<int, array{group_label?: string, value: string, row_count: string}>
     */
    public function aggregate(
        string $column,
        string $aggregation,
        ?string $groupBy,
        array $teams = [],
        array $fileIds = [],
    ): array {
        $aggregation = strtoupper($aggregation);
        if (!in_array($aggregation, self::ALLOWED_AGGREGATIONS, true)) {
            throw new \InvalidArgumentException("Invalid aggregation: {$aggregation}. Allowed: " . implode(', ', self::ALLOWED_AGGREGATIONS));
        }

        // group_by is resolved to a safe SQL column reference — never user-controlled
        $groupColumn = match ($groupBy) {
            'project' => 'f.project',
            'file' => 'f.name',
            default => null,
        };

        $isNumericAgg = $aggregation !== 'COUNT';

        $params     = ['column' => $column];
        $conditions = ["f.status = 'active'", 'r.data ->> :column IS NOT NULL'];

        // For numeric aggregations filter out non-numeric values to avoid cast errors
        if ($isNumericAgg) {
            $conditions[] = "(r.data ->> :column) ~ '^-?[0-9]+(\\.[0-9]+)?$'";
        }

        if (!empty($fileIds)) {
            $placeholders = [];
            foreach (array_values($fileIds) as $i => $id) {
                $key            = "fid{$i}";
                $params[$key]   = (int) $id;
                $placeholders[] = ":{$key}";
            }
            $conditions[] = 'r.file_id IN (' . implode(', ', $placeholders) . ')';
        } elseif (!empty($teams)) {
            $placeholders = [];
            foreach (array_values($teams) as $i => $team) {
                $key            = "proj{$i}";
                $params[$key]   = $team;
                $placeholders[] = ":{$key}";
            }
            $conditions[] = 'f.project IN (' . implode(', ', $placeholders) . ')';
        }

        $where = implode(' AND ', $conditions);

        $aggExpr = $isNumericAgg
            ? "{$aggregation}((r.data ->> :column)::numeric)"
            : "COUNT(r.data ->> :column)";

        if ($groupColumn !== null) {
            $sql = <<<SQL
                SELECT
                    {$groupColumn} AS group_label,
                    {$aggExpr} AS value,
                    COUNT(*) AS row_count
                FROM media_rows r
                JOIN media_files f ON f.id = r.file_id
                WHERE {$where}
                GROUP BY {$groupColumn}
                ORDER BY value DESC NULLS LAST
            SQL;
        } else {
            $sql = <<<SQL
                SELECT
                    {$aggExpr} AS value,
                    COUNT(*) AS row_count
                FROM media_rows r
                JOIN media_files f ON f.id = r.file_id
                WHERE {$where}
            SQL;
        }

        return $this->connection->fetchAllAssociative($sql, $params);
    }
}
