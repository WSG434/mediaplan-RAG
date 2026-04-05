<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MediaFile;
use App\Enum\MediaFileStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class MediaFileRepository extends ServiceEntityRepository implements MediaFileRepositoryInterface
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

    /**
     * @return array<int, array{id: int, name: string, team: string|null, rows_count: int|null, uploaded_at: string}>
     */
    public function findActiveWithStats(?string $team = null): array
    {
        $criteria = ['status' => MediaFileStatus::ACTIVE];
        if ($team !== null) {
            $criteria['team'] = $team;
        }

        $files = $this->findBy($criteria, ['uploadedAt' => 'DESC']);

        return array_map(static fn(MediaFile $f) => [
            'id'         => $f->getId(),
            'name'       => $f->getName(),
            'team'       => $f->getTeam(),
            'columns'    => $f->getColumns() ?? [],
            'rows_count' => $f->getRowsCount(),
            'uploaded_at' => $f->getUploadedAt()->toIso8601String(),
        ], $files);
    }
}
