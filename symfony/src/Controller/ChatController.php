<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\MediaFileRepository;
use App\Service\ChatToolsService;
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
        private readonly ChatToolsService $tools,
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

        // Phase 1: let the LLM pick a tool (non-streaming)
        $phase1 = $this->openai()->chat()->create([
            'model'       => $this->model,
            'messages'    => [
                ['role' => 'system', 'content' => "You are a media planning assistant. Use tools to answer the user's question."],
                ['role' => 'user',   'content' => $question],
            ],
            'tools'       => $this->tools->getToolDefinitions(),
            'tool_choice' => 'auto',
        ]);

        $choice    = $phase1->choices[0] ?? null;
        $toolCalls = $choice?->message->toolCalls ?? [];
        $useTools  = $choice?->finishReason === 'tool_calls' && count($toolCalls) > 0;

        if ($useTools) {
            $assistantMsg = [
                'role'       => 'assistant',
                'content'    => null,
                'tool_calls' => array_map(fn($tc) => [
                    'id'       => $tc->id,
                    'type'     => 'function',
                    'function' => ['name' => $tc->function->name, 'arguments' => $tc->function->arguments],
                ], $toolCalls),
            ];

            $messages = [
                ['role' => 'system', 'content' => $this->context->buildToolResultSystemPrompt()],
                ['role' => 'user',   'content' => $question],
                $assistantMsg,
            ];

            foreach ($toolCalls as $tc) {
                $args       = json_decode($tc->function->arguments, true) ?? [];
                $result     = $this->tools->execute($tc->function->name, $args, $teams, $fileIds);
                $messages[] = ['role' => 'tool', 'tool_call_id' => $tc->id, 'content' => $result];
            }

            return new StreamedResponse(fn() => $this->streamChat($messages), 200, $this->sseHeaders());
        }

        // Fallback: existing RAG path
        $rows         = $this->rag->query($question, $teams, $fileIds);
        $activeFiles  = $this->fileRepo->findActive();
        $systemPrompt = $this->context->buildSystemPrompt($rows, $activeFiles);

        $messages = [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user',   'content' => $question],
        ];

        return new StreamedResponse(fn() => $this->streamChat($messages), 200, $this->sseHeaders());
    }

    /** @param array<int, array<string, mixed>> $messages */
    private function streamChat(array $messages): void
    {
        $stream = $this->openai()->chat()->createStreamed([
            'model'    => $this->model,
            'messages' => $messages,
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
    }

    /** @return array<string, string> */
    private function sseHeaders(): array
    {
        return [
            'Content-Type'      => 'text/event-stream',
            'X-Accel-Buffering' => 'no',
            'Cache-Control'     => 'no-cache',
            'Connection'        => 'keep-alive',
        ];
    }

    private function openai(): Client
    {
        return $this->openai ??= \OpenAI::factory()
            ->withApiKey($this->apiKey)
            ->withBaseUri($this->baseUrl)
            ->make();
    }
}
