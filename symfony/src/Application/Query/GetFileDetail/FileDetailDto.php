<?php

declare(strict_types=1);

namespace App\Application\Query\GetFileDetail;

final readonly class FileDetailDto
{
    /**
     * @param string[]               $columns
     * @param array<string, mixed>[] $rows
     */
    public function __construct(
        public int     $id,
        public string  $name,
        public ?string $project,
        public string  $status,
        public array   $columns,
        public ?int    $rowsCount,
        public ?int    $successRowsCount,
        public ?int    $failedRowsCount,
        public string  $uploadedAt,
        public array   $rows,
        public int     $page,
        public int     $limit,
    ) {}
}
