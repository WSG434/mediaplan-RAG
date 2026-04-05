# Plan: OpenAI Function Calling для метаданных

## Context

Пользователи задают вопросы о метаданных (`"сколько документов загружено?"`, `"какие файлы есть?"`) — на них нельзя ответить через векторный поиск, т.к. cosine similarity ищет похожий контент, а не агрегаты из БД.

Решение — **OpenAI Function Calling**: модель сама решает, какой инструмент вызвать — семантический поиск или запрос метаданных. Это стандартный best-practice для подобных гибридных задач.

---

## Архитектура

### Новый поток запроса

```
POST /api/chat
  ↓
[Phase 1 — non-streaming] OpenAI + tools → LLM выбирает инструмент
  ├─ tool: get_files_metadata → запрос в БД → результат в messages
  ├─ tool: search_content     → RagService  → результат в messages
  └─ no tool call             → fallback: существующий RAG поток (без изменений)
  ↓
[Phase 2 — streaming] OpenAI с tool results в messages → SSE ответ
```

### Инструменты (tools)

| Tool | Когда | Что делает |
|---|---|---|
| `get_files_metadata` | "сколько файлов", "какие документы", "какие команды" | `findActive()` → count + per-file stats |
| `search_content` | вопросы о содержимом данных | `RagService::query()` |

---

## Файлы для изменения

### 1. NEW `symfony/src/Service/ChatToolsService.php`

```php
public function __construct(
    private readonly RagService $rag,
    private readonly MediaFileRepository $fileRepo,
) {}

public function getToolDefinitions(): array  // возвращает OpenAI tools format

public function execute(string $name, array $args, array $teams, array $fileIds): string  // JSON string

private function executeSearchContent(array $args, array $defaultTeams, array $defaultFileIds): string
private function executeGetFilesMetadata(array $args): string
```

**`getToolDefinitions()`** — два инструмента:
```php
[
    ['type' => 'function', 'function' => [
        'name' => 'search_content',
        'description' => 'Semantic search over media planning data. Use for questions about campaign metrics, budgets, reach, or any content inside files.',
        'parameters' => ['type'=>'object', 'properties' => [
            'query'    => ['type'=>'string'],
            'teams'    => ['type'=>'array', 'items'=>['type'=>'string']],
            'file_ids' => ['type'=>'array', 'items'=>['type'=>'integer']],
        ], 'required' => ['query']],
    ]],
    ['type' => 'function', 'function' => [
        'name' => 'get_files_metadata',
        'description' => 'Returns file metadata: count, names, teams, row counts, upload dates. Use for: "how many documents", "which files", "list files", "what teams".',
        'parameters' => ['type'=>'object', 'properties' => [
            'team' => ['type'=>'string'],
        ]],
    ]],
]
```

**`executeSearchContent()`**:
- Берёт `query` из args (если пусто — возвращает error JSON)
- Teams/fileIds из args если заданы, иначе fallback на `$defaultTeams` / `$defaultFileIds`
- `return json_encode(['rows' => $rows, 'count' => count($rows)])`

**`executeGetFilesMetadata()`**:
- Берёт optional `$team = $args['team'] ?? null`
- Вызывает `$this->fileRepo->findActiveWithStats($team)`
- `return json_encode(['total_files' => count($files), 'files' => $files])`

---

### 2. MODIFY `symfony/src/Repository/MediaFileRepository.php`

Добавить один метод (существующие не трогать):

```php
/**
 * @return array<int, array{id:int, name:string, team:string|null, rows_count:int|null, uploaded_at:string}>
 */
public function findActiveWithStats(?string $team = null): array
{
    $files = $team !== null
        ? $this->findBy(['status' => MediaFileStatus::ACTIVE, 'team' => $team], ['uploadedAt' => 'DESC'])
        : $this->findActive();  // reuse existing method

    return array_map(static fn(MediaFile $f) => [
        'id'         => $f->getId(),
        'name'       => $f->getName(),
        'team'       => $f->getTeam(),
        'rows_count' => $f->getRowsCount(),
        'uploaded_at' => $f->getUploadedAt()->toIso8601String(),
    ], $files);
}
```

---

### 3. MODIFY `symfony/src/Service/ContextBuilder.php`

Добавить метод для tool path (существующий `buildSystemPrompt()` не трогать):

```php
public function buildToolResultSystemPrompt(): string
{
    return <<<PROMPT
        You are a media planning analyst.
        Answer the user's question using the tool results provided in the conversation.
        Do not invent facts. If the tool results do not contain enough information, say so.

        Respond with a JSON object in this exact format (no markdown, no code blocks):
        {
          "answer": "concise data-driven answer",
          "metrics": [
            {"label": "metric name", "value": "formatted value", "trend": "best|worst|neutral"}
          ],
          "recommendation": "main actionable recommendation",
          "sources": []
        }

        Include 0–5 metrics. Use the same language as the user's question.
        For metadata questions (file count, names, teams) use empty arrays for metrics and sources.
        PROMPT;
}
```

---

### 4. MODIFY `symfony/src/Controller/ChatController.php`

Инжектировать `ChatToolsService`. Изменить метод `chat()` — двухфазный флоу:

**Phase 1** (перед StreamedResponse, синхронно):
```php
$phase1 = $this->openai()->chat()->create([
    'model'       => $this->model,
    'messages'    => [
        ['role' => 'system', 'content' => 'You are a media planning assistant. Use tools to answer the user\'s question.'],
        ['role' => 'user',   'content' => $question],
    ],
    'tools'       => $this->tools->getToolDefinitions(),
    'tool_choice' => 'auto',
]);

$choice    = $phase1->choices[0];
$toolCalls = $choice->message->toolCalls ?? [];
$useTools  = $choice->finishReason === 'tool_calls' && count($toolCalls) > 0;
```

**Tool path** (если `$useTools === true`):
```php
// Строим assistant message вручную (SDK может не иметь toArray())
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

return new StreamedResponse(fn() => $this->stream($messages), 200, $this->sseHeaders());
```

**Fallback RAG path** (если `$useTools === false`) — существующая логика без изменений:
```php
$rows         = $this->rag->query($question, $teams, $fileIds);
$activeFiles  = $this->fileRepo->findActive();
$systemPrompt = $this->context->buildSystemPrompt($rows, $activeFiles);

$messages = [
    ['role' => 'system', 'content' => $systemPrompt],
    ['role' => 'user',   'content' => $question],
];

return new StreamedResponse(fn() => $this->stream($messages), 200, $this->sseHeaders());
```

Вынести дублирующийся код потока и SSE-заголовков в приватные методы:
```php
private function stream(array $messages): void  // echo SSE chunks

private function sseHeaders(): array
```

---

## Trade-offs

- **Latency**: Phase 1 добавляет ~300-600ms на каждый запрос. Приемлемо для chat интерфейса.
- **Fallback**: если Phase 1 не выбрал инструмент, работает старый RAG — ничего не ломается.
- **tool_choice: auto** (не `required`) — LLM может не выбрать инструмент, тогда fallback. Это backward-compatible.

---

## Верификация

1. `POST /api/chat` с `{"question": "сколько документов загружено?"}` — должен вернуть JSON с `answer` содержащим число файлов
2. `POST /api/chat` с `{"question": "какие файлы загружены?"}` — список файлов в `answer`
3. `POST /api/chat` с контентным вопросом (о данных внутри файлов) — должен работать как раньше через RAG
4. Проверить что SSE stream работает корректно для обоих путей (через `curl --no-buffer` или DevTools)
