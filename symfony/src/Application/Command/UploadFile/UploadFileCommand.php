<?php

declare(strict_types=1);

namespace App\Application\Command\UploadFile;

final readonly class UploadFileCommand
{
    public function __construct(
        public string $filePath,
        public string $originalName,
        public string $mimeType,
        public ?string $team,
    ) {}
}
