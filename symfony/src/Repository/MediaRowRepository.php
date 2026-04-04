<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MediaFile;
use App\Entity\MediaRow;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class MediaRowRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MediaRow::class);
    }

    /** @return array<string, mixed>[] */
    public function findDataByFile(MediaFile $file, int $limit, int $offset): array
    {
        return $this->createQueryBuilder('r')
            ->select('r.data')
            ->where('r.file = :file')
            ->setParameter('file', $file)
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getSingleColumnResult();
    }
}
