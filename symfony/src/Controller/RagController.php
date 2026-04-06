<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\RagService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/rag')]
final class RagController extends AbstractController
{
    public function __construct(private readonly RagService $rag) {}

    #[Route('/query', methods: ['POST'])]
    public function query(Request $request): JsonResponse
    {
        $body = json_decode($request->getContent(), true);

        $question = trim((string) ($body['question'] ?? ''));
        if ($question === '') {
            return $this->json(['error' => 'question is required'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $projects = [];
        if (isset($body['projects']) && is_array($body['projects'])) {
            $projects = array_values(array_filter(array_map('strval', $body['projects'])));
        } elseif (isset($body['project']) && $body['project'] !== '') {
            $projects = [(string) $body['project']];
        }

        $rows = $this->rag->query($question, $projects);

        return $this->json(['rows' => $rows]);
    }
}
