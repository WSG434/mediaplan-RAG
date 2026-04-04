<?php

declare(strict_types=1);

namespace App\Application\Command\UploadFile;

final class DuplicateFileException extends \DomainException
{
    public function __construct(public readonly int $existingId)
    {
        parent::__construct('File already exists');
    }
}
