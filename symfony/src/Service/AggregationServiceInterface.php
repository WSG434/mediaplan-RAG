<?php

declare(strict_types=1);

namespace App\Service;

interface AggregationServiceInterface
{
    /**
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
    ): array;
}
