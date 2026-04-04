<?php

declare(strict_types=1);

namespace App\Application\Command\DeleteFile;

use App\Entity\MediaFile;
use App\Service\CacheService;
use Aws\S3\S3Client;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class DeleteFileHandler
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly S3Client $s3,
        private readonly CacheService $cache,
        #[Autowire(env: 'S3_BUCKET')]
        private readonly string $s3Bucket,
    ) {}

    public function __invoke(DeleteFileCommand $command): void
    {
        $file = $this->em->find(MediaFile::class, $command->fileId);
        if ($file === null) {
            throw new \DomainException('File not found');
        }

        $this->s3->deleteObject([
            'Bucket' => $this->s3Bucket,
            'Key'    => $file->getS3Key(),
        ]);

        $this->em->createQuery('DELETE FROM App\Entity\MediaRow r WHERE r.file = :file')
            ->setParameter('file', $file)
            ->execute();

        $fileId = $file->getId();

        $this->em->remove($file);
        $this->em->flush();

        $this->cache->deleteFileStatus($fileId);
        $this->cache->invalidateSchema();
        $this->cache->invalidateDashboard();
    }
}
