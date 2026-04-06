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
     * @return list<array{project: string|null, files: int, rows: int}>
     */
    public function getDashboardStats(): array
    {
        /** @var list<array{project: string|null, files: string, rows: string|null}> $raw */
        $raw = $this->createQueryBuilder('f')
            ->select('f.project AS project, COUNT(f.id) AS files, SUM(f.rowsCount) AS rows')
            ->where('f.status = :status')
            ->setParameter('status', MediaFileStatus::ACTIVE)
            ->groupBy('f.project')
            ->orderBy('rows', 'DESC')
            ->getQuery()
            ->getArrayResult();

        return array_map(
            static fn($r) => [
                'project' => $r['project'],
                'files'   => (int) $r['files'],
                'rows'    => (int) ($r['rows'] ?? 0),
            ],
            $raw,
        );
    }

    /**
     * @return array<int, array{id: int, name: string, project: string|null, columns: string[], rows_count: int|null, uploaded_at: string}>
     */
    public function findActiveWithStats(?string $project = null): array
    {
        $criteria = ['status' => MediaFileStatus::ACTIVE];
        if ($project !== null) {
            $criteria['project'] = $project;
        }

        $files = $this->findBy($criteria, ['uploadedAt' => 'DESC']);

        return array_map(static fn(MediaFile $f) => [
            'id'          => $f->getId(),
            'name'        => $f->getName(),
            'project'     => $f->getProject(),
            'columns'     => $f->getColumns() ?? [],
            'rows_count'  => $f->getRowsCount(),
            'uploaded_at' => $f->getUploadedAt()->toIso8601String(),
        ], $files);
    }
}
