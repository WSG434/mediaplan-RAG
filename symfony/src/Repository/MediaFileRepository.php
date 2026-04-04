<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MediaFile;
use App\Enum\MediaFileStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class MediaFileRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MediaFile::class);
    }

    public function findByMd5(string $md5): ?MediaFile
    {
        return $this->findOneBy(['md5Hash' => $md5]);
    }

    /** @return MediaFile[] */
    public function findAllOrderedByDate(): array
    {
        return $this->findBy([], ['uploadedAt' => 'DESC']);
    }

    /** @return MediaFile[] */
    public function findActive(): array
    {
        return $this->findBy(['status' => MediaFileStatus::ACTIVE]);
    }
}
