<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\MediaFile;
use App\Entity\MediaRow;
use App\Enum\MediaFileStatus;
use App\Message\EmbedFileMessage;
use App\Message\FileUploadedMessage;
use App\Service\CacheService;
use App\Service\ExcelParser;
use Aws\S3\S3Client;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler]
final class FileUploadedHandler
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly S3Client $s3,
        private readonly ExcelParser $parser,
        private readonly MessageBusInterface $bus,
        private readonly CacheService $cache,
        private readonly LoggerInterface $logger,
        #[Autowire(env: 'S3_BUCKET')]
        private readonly string $s3Bucket,
    ) {}

    public function __invoke(FileUploadedMessage $message): void
    {
        $file = $this->em->find(MediaFile::class, $message->fileId);
        if ($file === null) {
            $this->logger->error('MediaFile not found', ['id' => $message->fileId]);

            return;
        }

        $this->em->createQuery('DELETE FROM App\Entity\MediaRow r WHERE r.file = :file')
            ->setParameter('file', $file)
            ->execute();

        $file->markAsProcessing();
        $this->em->flush();
        $this->cache->setFileStatus($file->getId(), $file->getStatus()->value);

        $ext     = pathinfo($file->getName(), PATHINFO_EXTENSION);
        $tmpPath = sys_get_temp_dir() . '/' . uniqid('phoenix_', true) . '.' . $ext;

        try {
            $this->s3->getObject([
                'Bucket' => $this->s3Bucket,
                'Key'    => $file->getS3Key(),
                'SaveAs' => $tmpPath,
            ]);

            ['columns' => $columns, 'rows' => $rows] = $this->parser->parse($tmpPath);

            $file->setColumns($columns);

            $success  = 0;
            $failed   = 0;
            $batchSize = 0;

            foreach ($rows as $rowData) {
                try {
                    $this->em->persist(new MediaRow($file, $rowData));
                    $success++;
                } catch (\Throwable $e) {
                    $this->logger->warning('Failed to persist row', ['error' => $e->getMessage()]);
                    $failed++;
                }

                if (++$batchSize >= 100) {
                    $this->em->flush();
                    $batchSize = 0;
                }
            }

            if ($batchSize > 0) {
                $this->em->flush();
            }

            $file->markAsActive($success, $failed);
        } catch (\Throwable $e) {
            $this->logger->error('File processing failed', ['id' => $file->getId(), 'error' => $e->getMessage()]);
            $file->markAsFailed();
        } finally {
            if (file_exists($tmpPath)) {
                unlink($tmpPath);
            }
        }

        $this->em->flush();
        $this->cache->setFileStatus($file->getId(), $file->getStatus()->value);
        $this->cache->invalidateSchema();
        $this->cache->invalidateDashboard();

        if ($file->getStatus() === MediaFileStatus::ACTIVE) {
            $this->bus->dispatch(new EmbedFileMessage($file->getId()));
        }
    }
}
