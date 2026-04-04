<?php

namespace App\Message;

final class FileUploadedMessage
{
    public function __construct(
        public readonly int $fileId,
    ) {}
}
