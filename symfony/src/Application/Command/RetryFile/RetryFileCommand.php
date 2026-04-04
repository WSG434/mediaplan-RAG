<?php

declare(strict_types=1);

namespace App\Application\Command\RetryFile;

final readonly class RetryFileCommand
{
    public function __construct(public int $fileId) {}
}
