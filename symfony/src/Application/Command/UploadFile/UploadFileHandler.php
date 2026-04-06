<?php

declare(strict_types=1);

namespace App\Application\Command\UploadFile;

use App\Entity\MediaFile;
use App\Message\FileUploadedMessage;
use App\Repository\MediaFileRepository;
use App\Service\CacheService;
use Aws\S3\S3Client;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;

final class UploadFileHandler
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MediaFileRepository $repository,
        private readonly S3Client $s3,
        private readonly MessageBusInterface $bus,
        private readonly CacheService $cache,
        #[Autowire(env: 'S3_BUCKET')]
        private readonly string $s3Bucket,
        #[Autowire(env: 'S3_DOCS_PREFIX')]
        private readonly string $s3Prefix,
    ) {}

    public function __invoke(UploadFileCommand $command): int
    {
        $md5 = md5_file($command->filePath);
        if ($md5 === false) {
            throw new \RuntimeException('Cannot read uploaded file');
        }

        $existing = $this->repository->findByMd5($md5);
        if ($existing !== null) {
            if (!$existing->getStatus()->isRetryable()) {
                throw new DuplicateFileException($existing->getId());
            }
            $this->em->remove($existing);
            $this->em->flush();
        }

        $s3Key = sprintf('%s/%s/%s', $this->s3Prefix, $md5, $command->originalName);

        $this->s3->putObject([
            'Bucket'      => $this->s3Bucket,
            'Key'         => $s3Key,
            'SourceFile'  => $command->filePath,
            'ContentType' => $command->mimeType,
        ]);

        $basename  = pathinfo($command->originalName, PATHINFO_FILENAME);
        $project   = strstr($basename, '_', true) ?: $basename;

        $mediaFile = new MediaFile($command->originalName, $s3Key, $md5, $project);
        $this->em->persist($mediaFile);
        $this->em->flush();

        $this->cache->setFileStatus($mediaFile->getId(), $mediaFile->getStatus()->value);
        $this->bus->dispatch(new FileUploadedMessage($mediaFile->getId()));

        return $mediaFile->getId();
    }
}
