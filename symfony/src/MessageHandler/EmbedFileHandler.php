<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\EmbedFileMessage;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class EmbedFileHandler
{
    public function __construct(private readonly LoggerInterface $logger) {}

    public function __invoke(EmbedFileMessage $message): void
    {
        $this->logger->info('EmbedFileMessage received, handler not implemented yet (stage 4)', [
            'file_id' => $message->fileId,
        ]);
    }
}
