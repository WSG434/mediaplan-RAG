<?php

declare(strict_types=1);

namespace App\Application\Command\DeleteFile;

final readonly class DeleteFileCommand
{
    public function __construct(public int $fileId) {}
}
