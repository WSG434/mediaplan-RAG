<?php

declare(strict_types=1);

namespace App\Application\Query\GetFileDetail;

final readonly class GetFileDetailQuery
{
    public function __construct(
        public int $fileId,
        public int $page = 1,
        public int $limit = 50,
    ) {}
}
