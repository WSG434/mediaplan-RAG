<?php

declare(strict_types=1);

namespace App\Application\Command\RetryFile;

use App\Enum\MediaFileStatus;
use App\Message\FileUploadedMessage;
use App\Repository\MediaFileRepository;
use App\Service\CacheService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

final class RetryFileHandler
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MediaFileRepository $repository,
        private readonly MessageBusInterface $bus,
        private readonly CacheService $cache,
    ) {}

    public function __invoke(RetryFileCommand $command): void
    {
        $file = $this->repository->find($command->fileId);
        if ($file === null) {
            throw new \DomainException("File {$command->fileId} not found");
        }

        if (!in_array($file->getStatus(), [MediaFileStatus::FAILED, MediaFileStatus::QUEUED], true)) {
            throw new \DomainException('File cannot be retried in status: ' . $file->getStatus()->value);
        }

        $file->markAsQueued();
        $this->em->flush();
        $this->cache->setFileStatus($file->getId(), $file->getStatus()->value);
        $this->bus->dispatch(new FileUploadedMessage($file->getId()));
    }
}
