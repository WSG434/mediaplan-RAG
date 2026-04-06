<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\MediaFileRepository;
use App\Service\CacheService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/schema')]
final class SchemaController extends AbstractController
{
    public function __construct(
        private readonly MediaFileRepository $repository,
        private readonly CacheService $cache,
    ) {}

    #[Route('', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        $cached = $this->cache->getSchema();
        if ($cached !== null) {
            return $this->json($cached);
        }

        $schema = [];
        foreach ($this->repository->findActive() as $file) {
            $project = $file->getProject() ?? 'Unknown';
            foreach ($file->getColumns() ?? [] as $column) {
                if (!in_array($column, $schema[$project] ?? [], true)) {
                    $schema[$project][] = $column;
                }
            }
        }

        $this->cache->setSchema($schema);

        return $this->json($schema);
    }
}
