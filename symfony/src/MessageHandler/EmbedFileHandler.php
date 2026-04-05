<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\MediaFile;
use App\Entity\MediaRow;
use App\Message\EmbedFileMessage;
use App\Service\EmbeddingClientInterface;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class EmbedFileHandler
{
    private const int BATCH_SIZE = 20;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly EmbeddingClientInterface $embeddings,
        private readonly LoggerInterface $logger,
    ) {}

    public function __invoke(EmbedFileMessage $message): void
    {
        $file = $this->em->find(MediaFile::class, $message->fileId);
        if ($file === null) {
            $this->logger->error('MediaFile not found for embedding', ['id' => $message->fileId]);
            return;
        }

        $total = 0;

        while (true) {
            /** @var MediaRow[] $rows */
            $rows = $this->em->createQuery(
                'SELECT r FROM App\Entity\MediaRow r WHERE r.file = :file AND r.vector IS NULL ORDER BY r.id'
            )
                ->setParameter('file', $file)
                ->setMaxResults(self::BATCH_SIZE)
                ->getResult();

            if ($rows === []) {
                break;
            }

            $texts   = array_map(static fn (MediaRow $r) => self::rowToText($r->getData()), $rows);
            $vectors = $this->embeddings->embedBatch($texts);

            foreach ($rows as $i => $row) {
                $row->setVector($vectors[$i]);
            }

            $this->em->flush();

            $total += count($rows);
        }

        $this->logger->info('Embedding complete', ['file_id' => $message->fileId, 'rows' => $total]);
    }

    /** @param array<string, mixed> $data */
    private static function rowToText(array $data): string
    {
        $parts = [];
        foreach ($data as $key => $value) {
            if ($value !== null && $value !== '') {
                $parts[] = $key . ': ' . $value;
            }
        }

        return implode(' | ', $parts);
    }
}
