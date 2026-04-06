<?php

declare(strict_types=1);

namespace App\Service;

use Predis\ClientInterface;

class CacheService
{
    public function __construct(private readonly ClientInterface $redis) {}

    public function getFileStatus(int $id): ?string
    {
        $value = $this->redis->get("file:status:{$id}");

        return is_string($value) ? $value : null;
    }

    public function setFileStatus(int $id, string $status): void
    {
        $this->redis->set("file:status:{$id}", $status);
    }

    public function deleteFileStatus(int $id): void
    {
        $this->redis->del("file:status:{$id}");
    }

    /** @return array<string, string[]>|null */
    public function getSchema(): ?array
    {
        $value = $this->redis->get('schema:columns');
        if (!is_string($value)) {
            return null;
        }

        /** @var array<string, string[]> $decoded */
        $decoded = json_decode($value, true);

        return $decoded;
    }

    /** @param array<string, string[]> $schema */
    public function setSchema(array $schema): void
    {
        $this->redis->set('schema:columns', json_encode($schema));
    }

    public function invalidateSchema(): void
    {
        $this->redis->del('schema:columns');
    }

    public function invalidateDashboard(): void
    {
        $this->redis->del('dashboard:totals');
    }

    /** @return array{summary: array{total_files: int, total_rows: int, projects_count: int}, by_project: list<array{project: string|null, files: int, rows: int}>}|null */
    public function getDashboard(): ?array
    {
        $value = $this->redis->get('dashboard:totals');
        if (!is_string($value)) {
            return null;
        }

        /** @var array{summary: array{total_files: int, total_rows: int, projects_count: int}, by_project: list<array{project: string|null, files: int, rows: int}>} $decoded */
        $decoded = json_decode($value, true);

        return $decoded;
    }

    /** @param array{summary: array{total_files: int, total_rows: int, projects_count: int}, by_project: list<array{project: string|null, files: int, rows: int}>} $data */
    public function setDashboard(array $data): void
    {
        $this->redis->set('dashboard:totals', json_encode($data));
    }

    /** @return array<int, array{data: array<string, mixed>, score: float}>|null */
    public function getRagResult(string $key): ?array
    {
        $value = $this->redis->get($key);
        if (!is_string($value)) {
            return null;
        }

        /** @var array<int, array{data: array<string, mixed>, score: float}> $decoded */
        $decoded = json_decode($value, true);

        return $decoded;
    }

    /** @param array<int, array{data: array<string, mixed>, score: float}> $rows */
    public function setRagResult(string $key, array $rows): void
    {
        $this->redis->setex($key, 600, json_encode($rows));
    }
}
