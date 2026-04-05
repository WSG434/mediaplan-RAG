<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\MediaFileRepository;
use App\Service\ContextBuilder;
use App\Service\RagService;
use OpenAI\Client;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api')]
final class ChatController extends AbstractController
{
    private ?Client $openai = null;

    public function __construct(
        private readonly RagService $rag,
        private readonly ContextBuilder $context,
        private readonly MediaFileRepository $fileRepo,
        #[Autowire(env: 'OPENAI_API_KEY')]
        private readonly string $apiKey,
        #[Autowire(env: 'OPENAI_BASE_URL')]
        private readonly string $baseUrl,
        #[Autowire(env: 'OPENAI_CHAT_MODEL')]
        private readonly string $model,
    ) {}

    #[Route('/chat', methods: ['POST'])]
    public function chat(Request $request): Response
    {
        $body = json_decode($request->getContent(), true);

        $question = trim((string) ($body['question'] ?? ''));
        if ($question === '') {
            return $this->json(['error' => 'question is required'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $teams = [];
        if (isset($body['teams']) && is_array($body['teams'])) {
            $teams = array_values(array_filter(array_map('strval', $body['teams'])));
        }

        $fileIds = [];
        if (isset($body['fileIds']) && is_array($body['fileIds'])) {
            $fileIds = array_values(array_filter(array_map('intval', $body['fileIds'])));
        }

        $rows         = $this->rag->query($question, $teams, $fileIds);
        $activeFiles  = $this->fileRepo->findActive();
        $systemPrompt = $this->context->buildSystemPrompt($rows, $activeFiles);

        return new StreamedResponse(function () use ($systemPrompt, $question): void {
            $stream = $this->openai()->chat()->createStreamed([
                'model'    => $this->model,
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user',   'content' => $question],
                ],
            ]);

            foreach ($stream as $chunk) {
                $text = $chunk->choices[0]->delta->content ?? '';
                if ($text !== '') {
                    echo 'data: ' . json_encode(['text' => $text]) . "\n\n";
                    flush();
                }
            }

            echo "data: [DONE]\n\n";
            flush();
        }, 200, [
            'Content-Type'      => 'text/event-stream',
            'X-Accel-Buffering' => 'no',
            'Cache-Control'     => 'no-cache',
            'Connection'        => 'keep-alive',
        ]);
    }

    private function openai(): Client
    {
        return $this->openai ??= \OpenAI::factory()
            ->withApiKey($this->apiKey)
            ->withBaseUri($this->baseUrl)
            ->make();
    }
}
