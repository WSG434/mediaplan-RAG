<?php

declare(strict_types=1);

namespace App\Application\Command\RestoreFile;

final readonly class RestoreFileCommand
{
    public function __construct(public int $fileId) {}
}
