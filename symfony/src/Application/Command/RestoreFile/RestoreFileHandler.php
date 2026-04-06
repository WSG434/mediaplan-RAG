<?php

declare(strict_types=1);

namespace App\Application\Command\RestoreFile;

use App\Entity\MediaFile;
use App\Service\CacheService;
use Doctrine\ORM\EntityManagerInterface;

final class RestoreFileHandler
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CacheService $cache,
    ) {}

    public function __invoke(RestoreFileCommand $command): void
    {
        $file = $this->em->find(MediaFile::class, $command->fileId);
        if ($file === null) {
            throw new \DomainException('File not found');
        }

        $file->restore();
        $this->em->flush();

        $this->cache->setFileStatus($file->getId(), $file->getStatus()->value);
        $this->cache->invalidateSchema();
        $this->cache->invalidateDashboard();
    }
}
