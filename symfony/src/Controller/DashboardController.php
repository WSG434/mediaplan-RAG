<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\MediaFileRepository;
use App\Service\CacheService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class DashboardController extends AbstractController
{
    public function __construct(
        private readonly MediaFileRepository $repository,
        private readonly CacheService $cache,
    ) {}

    #[Route('/api/dashboard', methods: ['GET'])]
    public function index(): JsonResponse
    {
        $cached = $this->cache->getDashboard();
        if ($cached !== null) {
            return $this->json($cached);
        }

        $byTeam = $this->repository->getDashboardStats();

        $data = [
            'summary' => [
                'total_files'     => array_sum(array_column($byTeam, 'files')),
                'total_rows'      => array_sum(array_column($byTeam, 'rows')),
                'projects_count'  => count($byTeam),
            ],
            'by_project' => $byTeam,
        ];

        $this->cache->setDashboard($data);

        return $this->json($data);
    }
}
