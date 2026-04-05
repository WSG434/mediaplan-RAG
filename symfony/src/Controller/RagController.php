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

        $teams = [];
        if (isset($body['teams']) && is_array($body['teams'])) {
            $teams = array_values(array_filter(array_map('strval', $body['teams'])));
        } elseif (isset($body['team']) && $body['team'] !== '') {
            $teams = [(string) $body['team']];
        }

        $rows = $this->rag->query($question, $teams);

        return $this->json(['rows' => $rows]);
    }
}
