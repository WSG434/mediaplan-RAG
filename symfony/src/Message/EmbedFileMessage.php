<?php

namespace App\Message;

final class EmbedFileMessage
{
    public function __construct(
        public readonly int $fileId,
    ) {}
}
