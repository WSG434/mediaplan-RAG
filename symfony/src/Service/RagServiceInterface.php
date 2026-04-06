<?php

declare(strict_types=1);

namespace App\Service;

interface RagServiceInterface
{
    /**
     * @param  string[]  $teams
     * @param  int[]     $fileIds
     * @return array<int, array{data: array<string, mixed>, score: float, project: string|null}>
     */
    public function query(string $question, array $teams = [], array $fileIds = []): array;
}
