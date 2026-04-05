<?php

declare(strict_types=1);

namespace App\Command;

use App\Enum\MediaFileStatus;
use App\Service\CacheService;
use Carbon\CarbonImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:files:fail-stale', description: 'Mark stuck queued files as failed')]
final class FailStaleFilesCommand extends Command
{
    private const int STALE_AFTER_MINUTES = 15;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CacheService $cache,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $threshold = CarbonImmutable::now()->subMinutes(self::STALE_AFTER_MINUTES);

        $files = $this->em->createQuery(
            'SELECT f FROM App\Entity\MediaFile f
             WHERE f.status = :status AND f.uploadedAt < :threshold'
        )
            ->setParameter('status', MediaFileStatus::QUEUED)
            ->setParameter('threshold', $threshold)
            ->getResult();

        foreach ($files as $file) {
            $file->markAsFailed();
            $this->cache->setFileStatus($file->getId(), MediaFileStatus::FAILED->value);
            $output->writeln("Marked as failed: [{$file->getId()}] {$file->getName()}");
        }

        $this->em->flush();
        $output->writeln(sprintf('Done. %d file(s) marked as failed.', count($files)));

        return Command::SUCCESS;
    }
}
