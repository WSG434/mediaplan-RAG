<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\MediaFileRepositoryInterface;
use App\Service\ChatToolsService;
use App\Service\ContextBuilder;
use App\Service\InputGuardService;
use App\Service\OutputGuardService;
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
    private const int MAX_TOOL_ROUNDS = 3;

    private ?Client $openai = null;

    public function __construct(
        private readonly RagService $rag,
        private readonly ContextBuilder $context,
        private readonly MediaFileRepositoryInterface $fileRepo,
        private readonly ChatToolsService $tools,
        private readonly InputGuardService $inputGuard,
        private readonly OutputGuardService $outputGuard,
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

        try {
            $question = $this->inputGuard->validate($question);
        } catch (\InvalidArgumentException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $projects = [];
        if (isset($body['projects']) && is_array($body['projects'])) {
            $projects = array_values(array_filter(array_map('strval', $body['projects'])));
        }

        $fileIds = [];
        if (isset($body['fileIds']) && is_array($body['fileIds'])) {
            $fileIds = array_values(array_filter(array_map('intval', $body['fileIds'])));
        }

        // Agentic tool loop (non-streaming): LLM picks and calls tools until done
        $fileStats = $this->fileRepo->findActiveWithStats();
        $messages  = [
            ['role' => 'system', 'content' => $this->context->buildRoutingSystemPrompt($fileStats)],
            ['role' => 'user',   'content' => $question],
        ];

        $usedTools = false;
        for ($round = 0; $round < self::MAX_TOOL_ROUNDS; $round++) {
            $response  = $this->openai()->chat()->create([
                'model'       => $this->model,
                'messages'    => $messages,
                'tools'       => $this->tools->getToolDefinitions(),
                'tool_choice' => 'auto',
                'temperature' => 0,
            ]);

            $choice    = $response->choices[0] ?? null;
            $toolCalls = $choice?->message->toolCalls ?? [];

            if ($choice?->finishReason !== 'tool_calls' || count($toolCalls) === 0) {
                break;
            }

            $usedTools  = true;
            $messages[] = [
                'role'       => 'assistant',
                'content'    => null,
                'tool_calls' => array_map(fn($tc) => [
                    'id'       => $tc->id,
                    'type'     => 'function',
                    'function' => ['name' => $tc->function->name, 'arguments' => $tc->function->arguments],
                ], $toolCalls),
            ];

            foreach ($toolCalls as $tc) {
                $args       = json_decode($tc->function->arguments, true) ?? [];
                $result     = $this->tools->execute($tc->function->name, $args, $projects, $fileIds);
                $messages[] = ['role' => 'tool', 'tool_call_id' => $tc->id, 'content' => $result];
            }
        }

        if ($usedTools) {
            // Replace routing system prompt with answer-generation prompt
            $answerMessages    = array_slice($messages, 1);
            array_unshift($answerMessages, ['role' => 'system', 'content' => $this->context->buildToolResultSystemPrompt()]);

            return new StreamedResponse(fn() => $this->streamChat($answerMessages), 200, $this->sseHeaders());
        }

        // Fallback: existing RAG path
        $rows         = $this->rag->query($question, $projects, $fileIds);
        $activeFiles  = $this->fileRepo->findActive();
        $systemPrompt = $this->context->buildSystemPrompt($rows, $activeFiles);

        return new StreamedResponse(fn() => $this->streamChat([
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user',   'content' => $question],
        ]), 200, $this->sseHeaders());
    }

    /** @param array<int, array<string, mixed>> $messages */
    private function streamChat(array $messages): void
    {
        $stream = $this->openai()->chat()->createStreamed([
            'model'    => $this->model,
            'messages' => $messages,
        ]);

        // Buffer the full response so we can validate and mask PII before sending
        $buffer = '';
        foreach ($stream as $chunk) {
            $buffer .= $chunk->choices[0]->delta->content ?? '';
        }

        $validated = $this->outputGuard->validate($buffer);
        echo 'data: ' . json_encode(['text' => $validated]) . "\n\n";
        flush();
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
