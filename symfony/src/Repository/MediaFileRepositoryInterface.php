<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MediaFile;

interface MediaFileRepositoryInterface
{
    /** @return MediaFile[] */
    public function findActive(): array;

    /**
     * @return array<int, array{id: int, name: string, project: string|null, columns: string[], rows_count: int|null, uploaded_at: string}>
     */
    public function findActiveWithStats(?string $project = null): array;
}
