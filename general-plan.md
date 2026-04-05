# Mediaplan RAG — план реализации

## Стек

| Компонент | Технология |
|---|---|
| Фронтенд | Vue 3 + Vite + Pinia |
| Бэкенд | Symfony 8 + API Platform 4 |
| API | REST (OpenAPI 3.x auto) + GraphQL (для дашборда/таблиц) |
| Async | Symfony Messenger + RabbitMQ |
| БД | PostgreSQL 18 + pgvector (vector(1536)) |
| Очередь | RabbitMQ |
| Кэш | Redis |
| Хранилище файлов | Яндекс S3 |
| Эмбеддинги | OpenAI text-embedding-3-small |
| LLM | OpenAI gpt-4o-mini (SSE streaming) |
| Деплой | Docker Compose (`build/docker-compose.yml`) |

### REST vs GraphQL — разделение ответственности

| Эндпоинт | Протокол | Почему |
|---|---|---|
| `POST /api/files` | REST | multipart upload, нет в GraphQL |
| `GET /api/files/{id}/status` | REST | polling, простота |
| `POST /api/chat` | REST (SSE) | streaming — subscriptions GraphQL сложнее |
| Dashboard, таблица с фильтрами | **GraphQL** | фронт сам выбирает поля, гибкие фильтры |
| `GET /api/schema` | REST | простой кэшируемый запрос |

API Platform 4 генерирует оба протокола из одних Entity-атрибутов.  
GraphQL включается через `api_platform.graphql.enabled: true`.

---

## Сервисы и взаимодействие

```
┌──────────────────────────────────────────────────┐
│                 DOCKER COMPOSE                   │
│                                                  │
│  Vue 3          →  Symfony (API)                 │
│  Symfony        →  PostgreSQL + pgvector         │
│  Symfony        →  RabbitMQ (publish)            │
│  Symfony        →  Redis (кэш)                   │
│  Worker         →  RabbitMQ (consume)            │
│  Worker         →  PostgreSQL (write)            │
│  Worker         →  Redis (инвалидация)           │
│                                                  │
└──────────────────────────────────────────────────┘
         │                    │
         ▼                    ▼
   Яндекс S3           OpenAI API
  (файлы Excel)    (embeddings + chat)
```

**Symfony** — HTTP API, загрузка файлов, RAG-запросы, SSE стриминг  
**Worker** — тот же Docker-образ что Symfony, другая команда: `messenger:consume`  
**RabbitMQ** — брокер сообщений, две очереди: `file.uploaded` и `file.embed`  
**pgvector** — хранит векторы строк `vector(1536)`, поиск через `<=>` (cosine)  
**Redis** — кэш статусов файлов, RAG-результатов, агрегатов дашборда

---

## Где Redis реально ускоряет

| Что кэшируем | Ключ | TTL | Зачем |
|---|---|---|---|
| Статус файла | `file:status:{id}` | до инвалидации | Vue поллит каждые 2с, не гоняем SELECT |
| RAG результат | `rag:{hash(question+filters)}` | 10 мин | одинаковые вопросы → мгновенно |
| Агрегаты дашборда | `dashboard:totals` | до нового файла | не считаем SUM по 10к строк |
| Список колонок | `schema:columns` | до нового файла | не парсим media_files на каждый запрос |

Инвалидация при загрузке нового файла: `DEL dashboard:totals`, `DEL schema:columns`.

---

## Флоу 1 — загрузка файла

```
1. Vue        →  POST /api/files (multipart)
2. Symfony    →  MD5 хеш → проверка дубля в БД
              →  upload в Яндекс S3
              →  INSERT media_files (status=pending)
              →  SET Redis file:status:{id} = pending
              →  publish → RabbitMQ: file.uploaded
              →  return 202 Accepted {id}
3. Vue        →  GET /api/files/{id}/status
                 Symfony → GET Redis file:status:{id} → 1ms
4. Worker     →  consume file.uploaded
              →  скачать файл из S3
              →  PhpSpreadsheet → распарсить строки
              →  извлечь список колонок → UPDATE media_files.columns
              →  batch INSERT media_rows (data jsonb)
              →  UPDATE media_files (status=parsed, rows_count=N)
              →  SET Redis file:status:{id} = parsed
              →  DEL Redis schema:columns, dashboard:totals
              →  publish → RabbitMQ: file.embed
5. Worker     →  consume file.embed
              →  берёт строки пачками по 20
              →  serialize row → text
              →  POST OpenAI /embeddings → vector[1536]
              →  UPDATE media_rows SET vector = $vector
              →  UPDATE media_files status=ready
              →  SET Redis file:status:{id} = ready
6. Vue        →  polling вернул status=ready → файл активен
```

---

## Флоу 2 — вопрос в чате (Agentic Tool Loop)

```
1. Vue        →  POST /api/chat {question, teams[], fileIds[]}
2. Symfony    →  InputGuardService → max 2000 символов, проверка на prompt injection
3. Symfony    →  buildRoutingSystemPrompt(fileStats) → system prompt с контекстом файлов

Agentic loop (max 3 раунда):
4. Symfony    →  POST OpenAI /chat/completions {tools, tool_choice: auto, temperature: 0}
              →  если finish_reason = tool_calls:
                   search_content   → RagService (Redis кэш → embed → SELECT TOP-20)
                   get_files_metadata → MediaFileRepository::findActiveWithStats()
                   aggregate_data   → AggregationService (SUM/AVG/COUNT/MIN/MAX)
                   → добавить tool results в messages[] → следующий раунд
              →  если finish_reason = stop → выход из loop

5. Symfony    →  POST OpenAI /chat/completions (stream=true) с tool results в контексте
              →  буферизовать полный ответ
6. Symfony    →  OutputGuardService → валидация JSON схемы + PII masking
7. Vue        →  SSE: один чанк {"text": "<полный JSON>"} + [DONE]
              →  парсит JSON → рендерит карточки metrics/recommendation
```

Fallback (если LLM не вызвал ни одного инструмента): прямой RAG → stream без буферизации.

### Формат SSE

```
data: {"text": "{\"answer\":\"...\",\"metrics\":[...],\"recommendation\":\"...\",\"sources\":[]}"}
data: [DONE]
```

### Формат финального JSON ответа от LLM

```json
{
  "answer": "текст ответа",
  "metrics": [
    {"label": "TikTok CPM", "value": "43 ₽", "trend": "best"},
    {"label": "LinkedIn CPM", "value": "1111 ₽", "trend": "worst"}
  ],
  "recommendation": "главная рекомендация",
  "sources": [42, 87, 103]
}
```

---

## Схема БД

Актуальная схема — в [docs/db/erd.md](docs/db/erd.md).

```sql
CREATE EXTENSION vector;

CREATE TABLE media_files (
    id          BIGSERIAL PRIMARY KEY,
    name        TEXT         NOT NULL,
    s3_key      TEXT         NOT NULL,
    md5_hash    VARCHAR(32)  NOT NULL UNIQUE,
    status      VARCHAR(20)  NOT NULL DEFAULT 'queued',
    team        TEXT,
    columns            JSONB,
    uploaded_at        TIMESTAMPTZ  NOT NULL DEFAULT NOW(),
    rows_count         INT,
    success_rows_count INT,
    failed_rows_count  INT
);

CREATE TABLE media_rows (
    id         BIGSERIAL PRIMARY KEY,
    file_id    BIGINT NOT NULL REFERENCES media_files(id) ON DELETE CASCADE,
    data       JSONB  NOT NULL,
    vector     vector(1536),
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX idx_media_rows_file_id ON media_rows (file_id);
CREATE INDEX idx_media_rows_vector ON media_rows USING hnsw (vector vector_cosine_ops) WHERE vector IS NOT NULL;
```

---

## Пагинация

Используем cursor-based вместо OFFSET — работает одинаково быстро на любой странице.

```sql
-- OFFSET — тормозит (читает все предыдущие строки)
SELECT * FROM media_rows LIMIT 50 OFFSET 5000

-- cursor-based — прыгает по индексу сразу
SELECT * FROM media_rows
WHERE file_id = $1
  AND id > $last_cursor
ORDER BY id
LIMIT 50
```

Ответ API:

```json
{
  "data": [ ...50 строк... ],
  "meta": {
    "next_cursor": 4872,
    "has_more": true,
    "total": 10000
  }
}
```

`total` берём из `media_files.rows_count` — не делаем `COUNT(*)` на каждый запрос.

---

## Колонки на фронт

Фронт не знает заранее структуру файла. Схема:

```
GET /api/files → список файлов, каждый содержит свои columns
```

```json
{
  "id": 1,
  "name": "team1_digital.xlsx",
  "team": "Digital",
  "status": "ready",
  "rows_count": 30,
  "columns": ["channel", "campaign", "budget", "impressions", "cpm", "ctr", "status"]
}
```

Vue получил файл → знает его колонки → строит заголовки таблицы динамически.  
Данные строки: `row.data["channel"]`, `row.data["budget"]` и т.д.

Для общей таблицы по всем файлам — отдельный endpoint:

```
GET /api/schema → объединённые колонки всех активных файлов по командам
```

```json
{
  "Digital":  ["channel", "campaign", "budget", "cpm", "ctr"],
  "Offline":  ["media_type", "carrier", "city", "grp", "reach"],
  "Brand":    ["platform", "blogger", "er", "likes", "reposts"]
}
```

Результат кэшируется в Redis `schema:columns`, инвалидируется при загрузке нового файла.

---

## Структура проекта

```
/
├── general-plan.md
├── HANDOFF.md                            ← сводка для передачи контекста
├── setup.md                              ← команды для воспроизведения скелетонов
├── env.md                                ← шаблоны .env файлов
├── docs/
│   ├── api/openapi.yaml                  ← spec-first контракт REST эндпоинтов
│   ├── db/erd.md                         ← Mermaid ERD
│   ├── infra/architecture.md             ← контейнеры и зависимости
│   └── flows/user-flows.md              ← sequence diagrams
├── build/
│   ├── docker-compose.yml               ← name: phoenix
│   ├── .env.example
│   └── docker/
│       ├── php/Dockerfile               ← php:8.4-fpm + amqp + redis + gd
│       ├── nginx/conf.d/default.conf
│       ├── vue/Dockerfile
│       └── postgres/init/extensions.sql ← CREATE EXTENSION vector (для новых контейнеров)
├── symfony/
│   ├── src/
│   │   ├── Application/
│   │   │   ├── Command/
│   │   │   │   ├── UploadFile/          ← UploadFileCommand, UploadFileHandler, DuplicateFileException
│   │   │   │   ├── DeleteFile/          ← DeleteFileCommand, DeleteFileHandler
│   │   │   │   ├── RetryFile/           ← RetryFileCommand, RetryFileHandler
│   │   │   │   └── ArchiveFile/         ← ArchiveFileCommand, ArchiveFileHandler
│   │   │   └── Query/
│   │   │       └── GetFileDetail/       ← GetFileDetailQuery, GetFileDetailHandler, FileDetailDto
│   │   ├── Controller/
│   │   │   ├── FileController.php       ← REST endpoints /api/files/*
│   │   │   ├── SchemaController.php     ← GET /api/schema
│   │   │   ├── RagController.php        ← POST /api/rag/query
│   │   │   └── ChatController.php       ← POST /api/chat (agentic loop + SSE)
│   │   ├── Entity/
│   │   │   ├── MediaFile.php            ← богатая модель, доменные методы
│   │   │   └── MediaRow.php
│   │   ├── Enum/
│   │   │   └── MediaFileStatus.php      ← QUEUED | PROCESSING | ACTIVE | ARCHIVED | FAILED
│   │   ├── Message/
│   │   │   ├── FileUploadedMessage.php
│   │   │   └── EmbedFileMessage.php
│   │   ├── MessageHandler/
│   │   │   ├── FileUploadedHandler.php  ← S3 → ExcelParser → batch INSERT → markAsActive
│   │   │   └── EmbedFileHandler.php     ← строки → текст → embedBatch → vector → pgvector
│   │   ├── Repository/
│   │   │   ├── MediaFileRepository.php
│   │   │   ├── MediaFileRepositoryInterface.php
│   │   │   └── MediaRowRepository.php
│   │   └── Service/
│   │       ├── ExcelParser.php          ← PhpSpreadsheet → rows + columns (xlsx + xls)
│   │       ├── CacheService.php         ← Redis: status + schema + rag кэш
│   │       ├── EmbeddingClientInterface.php
│   │       ├── EmbeddingClient.php      ← OpenAI /embeddings, батчи по 20
│   │       ├── RagService.php           ← embed вопроса → Redis → SELECT TOP-20 <=> cosine
│   │       ├── RagServiceInterface.php
│   │       ├── AggregationService.php   ← SUM/AVG/COUNT/MIN/MAX по колонке media_rows с groupBy
│   │       ├── AggregationServiceInterface.php
│   │       ├── ChatToolsService.php     ← определения tools + execute (search/metadata/aggregate)
│   │       ├── ContextBuilder.php       ← system prompts: routing, tool result, RAG fallback
│   │       ├── InputGuardService.php    ← max 2000 символов, prompt injection защита
│   │       ├── OutputGuardService.php   ← валидация JSON схемы + PII masking
│   │       └── PiiMaskingService.php    ← email, RU телефон, банк. карта, паспорт, ФИО
│   ├── tests/
│   │   ├── bootstrap.php                ← cache:clear → schema:drop → schema:create
│   │   ├── Support/
│   │   │   └── FakeS3Client.php         ← hand-rolled S3 fake (PHPUnit 13 совместимый)
│   │   ├── Fixtures/
│   │   │   ├── normal.xlsx / normal.xls
│   │   │   ├── edge_cases.xlsx
│   │   │   ├── headers_only.xlsx
│   │   │   ├── empty_rows_only.xlsx
│   │   │   ├── invalid.bin
│   │   │   └── samples/                 ← реальные файлы для ручного теста (gitignored)
│   │   ├── Unit/
│   │   │   ├── Entity/MediaFileTest.php
│   │   │   ├── Enum/MediaFileStatusTest.php
│   │   │   └── Service/                 ← ExcelParser, InputGuard, OutputGuard, PiiMasking, ChatTools
│   │   └── Integration/
│   │       ├── Command/                 ← UploadFile, DeleteFile, RetryFile, ArchiveFile
│   │       ├── Query/                   ← GetFileDetail
│   │       ├── MessageHandler/          ← FileUploadedHandler, EmbedFileHandler
│   │       └── Service/                 ← RagServiceTest
│   └── rules/
│       ├── QA.md                        ← соглашения по тестированию
│       └── QAList.md                    ← список сценариев и покрытие
└── vue/
    └── src/
        ├── views/
        ├── components/
        ├── stores/
        └── api/
```

---

## .env (шаблон)

Актуальные шаблоны — в `env.md`. Хосты используют container_name контейнеров.

```env
# symfony/.env
DATABASE_URL=postgresql://app:secret@phoenix-postgres:5432/phoenix?serverVersion=18&charset=utf8
MESSENGER_TRANSPORT_DSN=amqp://guest:guest@phoenix-rabbitmq:5672/%2f/messages
REDIS_URL=redis://phoenix-redis:6379
DEFAULT_URI=http://localhost:8090

OPENAI_API_KEY=sk-...
OPENAI_EMBEDDING_MODEL=text-embedding-3-small
OPENAI_CHAT_MODEL=gpt-4o-mini
OPENAI_BASE_URL=https://api.openai.com/v1

S3_ENDPOINT=https://storage.yandexcloud.net
S3_KEY=your-access-key-id
S3_SECRET=your-secret-access-key
S3_BUCKET=phoenix
S3_REGION=ru-central1

CORS_ALLOW_ORIGIN=http://localhost:5173
```

> Переход на локальную LLM в будущем — только поменять `OPENAI_BASE_URL`,
> `OPENAI_CHAT_MODEL`, `OPENAI_EMBEDDING_MODEL`. Код не трогать.

---

## Этапы реализации

### Этап 1 — Инфраструктура ✅

**Начат:** 2026-04-03  
**Завершён:** 2026-04-04

**Результат:** `docker compose up` — все контейнеры поднимаются, сервисы видят друг друга

- [x] `build/docker-compose.yml` — nginx + php-fpm + worker + postgres + rabbitmq + redis + vue
- [x] Symfony 8 skeleton + API Platform + Doctrine + Messenger + AMQP transport
- [x] Vue skeleton — vue-router, pinia, axios, proxy на nginx
- [x] `build/.env.example` + `env.md` с шаблонами переменных

**Запуск:**
```bash
cd build
cp .env.example .env
docker compose up -d --build
```

Контейнеры: `phoenix-nginx` (8090), `phoenix-vue` (5173), `phoenix-php-fpm`, `phoenix-worker`, `phoenix-postgres` (5434), `phoenix-rabbitmq` (5673/15673), `phoenix-redis` (6380).

---

### Этап 2 — Схема БД ✅

**Завершён:** 2026-04-04

**Результат:** таблицы созданы, pgvector активен, миграции воспроизводимы

- [x] Entity `MediaFile` — богатая модель, приватные свойства, геттеры, конструктор с параметрами
  - Доменные методы: `markAsProcessing()`, `markAsActive(int $success, int $failed)`, `markAsFailed()`, `archive()`, `clearReviewFlag()`
  - `markAsActive()` сам ставит `FAILED` если `$successRows === 0`
  - Поля: `rowsCount`, `successRowsCount`, `failedRowsCount`, `isReviewNeeded`
- [x] Entity `MediaRow` — `Pgvector\Vector` для vector поля, `array<string, mixed>` для data
- [x] Enum `MediaFileStatus` — `QUEUED | PROCESSING | ACTIVE | ARCHIVED | FAILED` (UPPER_CASE)
- [x] Миграция `Version20260404123649` — pgvector extension, HNSW partial index, named FK
- [x] PostgreSQL 18, volume mount `/var/lib/postgresql` (требование pg18+)
- [x] `mapping_types: vector: vector` в doctrine.yaml — нужно для интроспекции схемы
- [x] Known drift: `diff` всегда генерирует `DROP INDEX idx_media_rows_vector` + `ALTER vector TYPE vector(1536)` — удалять

**Ключевые соглашения принятые в этапе:**
- Богатая модель — бизнес-правила в entity, не в сервисах
- Boolean свойства с префиксом `is*`
- Enum cases — `UPPER_CASE`
- Даты: свойство `\DateTimeImmutable`, задаётся `CarbonImmutable::now()`, геттер возвращает `CarbonImmutable::instance()`
- Все колонки с явными `name:`, `type:` в атрибутах ORM
- Статусы — строки (не цифры), без CHECK constraint (PHP enum достаточно)
- `text` вместо `varchar` там где нет бизнес-ограничения длины

---

### Этап 3 — Загрузка файлов, CRUD, фронт ✅

**Завершён:** 2026-04-05

**Результат:** Excel загружается → S3 → строки в БД → дубли отклоняются → статус в Redis → Vue отображает

**Архитектура:** CQRS — Application/Command (UploadFile, DeleteFile, RetryFile, ArchiveFile) + Application/Query (GetFileDetail)

- [x] `CacheService` — Redis: `getFileStatus`, `setFileStatus`, `invalidateSchema`
- [x] `ExcelParser` — PhpSpreadsheet → `array<string, mixed>[]` строки + `string[]` колонки (xlsx + xls)
- [x] `POST /api/files` → `UploadFileHandler` — multipart, MD5 дедупликация, upload S3, INSERT MediaFile, publish `FileUploadedMessage`
- [x] `DELETE /api/files/{id}` → `DeleteFileHandler` — удаление из S3 + БД + Redis
- [x] `POST /api/files/{id}/retry` → `RetryFileHandler` — повторная обработка FAILED файлов
- [x] `PATCH /api/files/{id}/archive` → `ArchiveFileHandler` — архивирование ACTIVE файлов
- [x] `GET /api/files/{id}` → `GetFileDetailHandler` — детали файла + cursor-пагинация строк
- [x] `GET /api/schema` → `SchemaController` — колонки ACTIVE файлов, кэш Redis
- [x] `FileUploadedHandler` — скачать S3 → ExcelParser → batch INSERT MediaRow → markAsActive → publish EmbedFileMessage
- [x] Vue: загрузка файлов, список, polling статуса, таблица строк

#### Redis ключи

| Ключ | TTL | Значение |
|---|---|---|
| `file:status:{id}` | до инвалидации | строка статуса |
| `schema:columns` | до нового файла | JSON колонки |

---

### Этап 4 — Тесты ✅

**Завершён:** 2026-04-05

**Результат:** 60 тестов, все зелёные. PHPUnit 13, KernelTestCase для интеграционных.

- [x] Bootstrap: `cache:clear` → `schema:drop --full-database` → `schema:create`
- [x] `FakeS3Client` — hand-rolled fake (extends S3Client, overrides `__call`), совместим с PHPUnit 13
- [x] Unit: `MediaFileTest` (12), `MediaFileStatusTest` (2)
- [x] Integration/Command: `UploadFileHandlerTest` (7), `DeleteFileHandlerTest` (5), `RetryFileHandlerTest` (5), `ArchiveFileHandlerTest` (2)
- [x] Integration/Query: `GetFileDetailHandlerTest` (7)
- [x] Integration/MessageHandler: `FileUploadedHandlerTest` (9)
- [x] Fixtures: `normal.xlsx`, `normal.xls`, `edge_cases.xlsx`, `headers_only.xlsx`, `empty_rows_only.xlsx`, `invalid.bin`
- [x] pgvector: устанавливается один раз как superuser; для новых контейнеров — `build/docker/postgres/init/extensions.sql`

**Ключевые решения:**
- `createStub()` для зависимостей без assertions; `createMock()` только с `expects()->once()`
- `Envelope` final → всегда `->willReturn(new Envelope(new \stdClass()))`
- `tests/Fixtures/samples/` в `.gitignore` — реальные тестовые файлы не в VCS

Список сценариев и покрытие — в [symfony/rules/QAList.md](symfony/rules/QAList.md).

---

### Этап 5 — Эмбеддинги и векторный поиск ✅

**Завершён:** 2026-04-05

**Результат:** строки проиндексированы, similarity search возвращает релевантные результаты

- [x] `EmbeddingClient` — OpenAI `/embeddings`, батчи по 20, lazy OpenAI client init
- [x] `EmbedFileHandler` — consume `file.embed`, строки → текст → вектор → pgvector
- [x] `RagService` — embed вопроса → проверка Redis кэша (TTL 10 мин) → SELECT TOP-20 → SET кэш
- [x] `POST /api/rag/query` — векторный поиск: question + ?team → TOP-20 rows с score
- [x] `CacheService::getRagResult/setRagResult` — ключ `rag:{md5(question|team)}`

#### Формат текста строки для эмбеддинга

```
channel: TikTok | campaign: Summer2024 | budget: 50000 | impressions: 1200000 | cpm: 41.67
```

#### SQL similarity query

```sql
SELECT r.data, 1 - (r.vector <=> :vector::vector) AS score
FROM media_rows r
JOIN media_files f ON f.id = r.file_id
WHERE r.vector IS NOT NULL
  AND f.status = 'active'
  AND (:team::text IS NULL OR f.team = :team)
ORDER BY r.vector <=> :vector::vector
LIMIT 20
```

```sql
SELECT r.data, 1 - (r.vector <=> $1::vector) AS score
FROM media_rows r
JOIN media_files f ON f.id = r.file_id
WHERE r.vector IS NOT NULL
  AND f.status = 'active'
  AND ($2::text IS NULL OR f.team = $2)
ORDER BY r.vector <=> $1::vector
LIMIT 20
```

---

### Этап 6 — RAG чат с agentic tool loop ✅

**Завершён:** 2026-04-06

**Результат:** пишешь вопрос → LLM сам выбирает инструменты → получаешь структурированный ответ

- [x] `ContextBuilder` — system prompts: routing (с контекстом файлов), tool result, RAG fallback
- [x] `ChatToolsService` — определения tools + execute: `search_content`, `get_files_metadata`, `aggregate_data`
- [x] `ChatController` — agentic loop до 3 раундов, fallback на прямой RAG, `streamChat()` / `sseHeaders()`
- [x] `AggregationService` — SUM/AVG/COUNT/MIN/MAX по любой колонке JSONB, фильтры teams/fileIds, groupBy
- [x] `InputGuardService` — max 2000 символов, паттерны prompt injection
- [x] `OutputGuardService` — валидация JSON схемы ответа, graceful fallback для plain text
- [x] `PiiMaskingService` — email, RU телефон, банк. карта, паспорт, ФИО (патроним)
- [x] `MediaFileRepository::findActiveWithStats()` — список файлов с row count для routing prompt
- [x] Интерфейсы для тестируемости: `RagServiceInterface`, `AggregationServiceInterface`, `MediaFileRepositoryInterface`
- [x] Vue: `ChatView.vue` — fetch + ReadableStream, история в Pinia, карточки metrics/recommendation
- [x] Unit тесты: `InputGuardService`, `OutputGuardService`, `PiiMaskingService`, `ChatToolsService`
- [x] Vue: `App.vue` — пароль-защита через модалку (пароль в коде, флаг в `localStorage`)

**Ключевые решения:**
- Ответ буферизуется полностью перед отправкой (не чанками) — OutputGuard должен видеть весь JSON
- Routing system prompt содержит список активных файлов — LLM знает что доступно
- `aggregate_data` использует whitelist для имён агрегаций и enum для groupBy — SQL injection невозможен

---

### Этап 7 — Таблица и дашборд (~1 день)

**Результат:** полноценный UI — обзор, таблица с фильтрами, чат. MVP готов

#### Подготовка (перед стартом этапа)

```bash
docker exec phoenix-php-fpm composer require symfony/twig-bundle symfony/asset
```

В `config/packages/api_platform.yaml` включить:
```yaml
enable_swagger_ui: true
docs_formats:
    jsonopenapi: ['application/vnd.openapi+json']
    json: ['application/json']
    html: ['text/html']
```

#### Задачи

- [ ] GraphQL: запросы для `MediaRow` с фильтрами team/status/period и cursor-пагинацией
- [ ] GraphQL: агрегаты для дашборда (KPI по командам)
- [ ] Vue: `DataTable.vue` — колонки из API (`/api/schema`), динамические фильтры, горизонтальный скролл
- [ ] Vue: `DashboardView.vue` — KPI-карточки + бар-чарт (Chart.js)
- [ ] `GET /api/dashboard` (REST) — агрегаты по командам, кэш Redis `dashboard:totals`

---

## После MVP

| Задача | Зачем |
|---|---|
| Авторизация (JWT) | роли, команды, права на файлы |
| Локальная LLM (Ollama) | данные не покидают сервер |
| Версионирование файлов | история изменений медиапланов |
| Kafka | замена RabbitMQ при высоких нагрузках |
| Экспорт ответов | скачать аналитику в PDF/Excel |
| GraphQL subscriptions | real-time обновления дашборда |
