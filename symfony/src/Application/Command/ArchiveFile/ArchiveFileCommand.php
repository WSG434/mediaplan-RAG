<?php

declare(strict_types=1);

namespace App\Application\Command\ArchiveFile;

final readonly class ArchiveFileCommand
{
    public function __construct(public int $fileId) {}
}
