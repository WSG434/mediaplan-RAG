# User Flows

## Flow 1 — File Upload

```mermaid
sequenceDiagram
    actor User
    participant Vue
    participant Nginx
    participant PHP as Symfony (php-fpm)
    participant Redis
    participant Rabbit as RabbitMQ
    participant Worker
    participant S3 as Яндекс S3
    participant OpenAI

    User->>Vue: drag & drop Excel файл
    Vue->>Nginx: POST /api/files (multipart)
    Nginx->>PHP: proxy
    PHP->>PHP: MD5 хеш → проверка дубля в БД
    alt файл уже загружен
        PHP-->>Vue: 409 Conflict
    end
    PHP->>S3: upload xlsx
    PHP->>PHP: INSERT media_files (status=queued)
    PHP->>Redis: SET file:status:{id} = queued
    PHP->>Rabbit: publish file.uploaded {fileId}
    PHP-->>Vue: 202 Accepted {id}

    loop polling каждые 2с
        Vue->>PHP: GET /api/files/{id}/status
        PHP->>Redis: GET file:status:{id}
        Redis-->>PHP: queued / parsed / active
        PHP-->>Vue: {status}
    end

    Worker->>Rabbit: consume file.uploaded
    Worker->>S3: download xlsx
    Worker->>Worker: PhpSpreadsheet → rows + columns
    Worker->>PHP: INSERT media_rows (batch)
    Worker->>PHP: UPDATE media_files (status=parsed, columns, rows_count)
    Worker->>Redis: SET file:status:{id} = parsed
    Worker->>Redis: DEL schema:columns, dashboard:totals
    Worker->>Rabbit: publish file.embed {fileId}

    Worker->>Rabbit: consume file.embed
    loop батчи по 20 строк
        Worker->>OpenAI: POST /embeddings [texts]
        OpenAI-->>Worker: vectors[1536]
        Worker->>PHP: INSERT embeddings
    end
    Worker->>PHP: UPDATE media_files (status=active)
    Worker->>Redis: SET file:status:{id} = active

    Vue-->>User: статус = active, файл активен
```

---

## Flow 2 — Chat (Agentic Tool Loop + SSE)

```mermaid
sequenceDiagram
    actor User
    participant Vue
    participant PHP as Symfony (php-fpm)
    participant Redis
    participant OpenAI
    participant PG as PostgreSQL (pgvector)

    User->>Vue: вводит вопрос + фильтры (projects[], fileIds[])
    Vue->>PHP: POST /api/chat {question, projects, fileIds}

    PHP->>PHP: InputGuardService — max 2000 символов, проверка на prompt injection
    alt невалидный вопрос
        PHP-->>Vue: 422 Unprocessable Entity
    end

    PHP->>PHP: buildRoutingSystemPrompt(fileStats)

    loop Agentic tool loop (max 3 раунда)
        PHP->>OpenAI: POST /chat/completions {tools, tool_choice: auto, temperature: 0}
        OpenAI-->>PHP: finish_reason = tool_calls | stop

        alt finish_reason = tool_calls
            loop каждый tool_call
                alt search_content
                    PHP->>Redis: GET rag:{hash}
                    alt cache MISS
                        PHP->>OpenAI: POST /embeddings [query]
                        OpenAI-->>PHP: vector[1536]
                        PHP->>PG: SELECT TOP-20 ORDER BY vector <=> $q
                        PG-->>PHP: релевантные строки
                        PHP->>Redis: SET rag:{hash} TTL 10min
                    end
                else get_files_metadata
                    PHP->>PG: findActiveWithStats(?project)
                    PG-->>PHP: список файлов
                else aggregate_data
                    PHP->>PG: SUM/AVG/COUNT/MIN/MAX по колонке
                    PG-->>PHP: агрегат
                end
                PHP->>PHP: добавить tool result в messages[]
            end
        else finish_reason = stop
            Note over PHP: выход из loop
        end
    end

    PHP->>OpenAI: POST /chat/completions (stream=true) с tool results в контексте
    PHP->>PHP: буферизовать полный ответ от OpenAI

    PHP->>PHP: OutputGuardService — валидация JSON схемы + PII masking

    PHP-->>Vue: text/event-stream (SSE)
    PHP-->>Vue: data: {"text": "<полный JSON>"}
    PHP-->>Vue: data: [DONE]

    Vue->>Vue: парсит JSON → рендерит карточки metrics/recommendation
    Vue-->>User: итоговый ответ с метриками
```

---

## Покрытие тестами

| # | Сценарий / метод | Тест-класс | Статус |
|---|---|---|---|
| S1 | Загрузка нового медиаплана | `Integration/Command/UploadFileHandlerTest` | DONE |
| S2 | Успешная обработка файла воркером | `Integration/MessageHandler/FileUploadedHandlerTest` | DONE |
| S3 | Обработка файла с ошибкой | `Integration/MessageHandler/FileUploadedHandlerTest` | DONE |
| S4 | Повтор обработки провального файла | `Integration/Command/RetryFileHandlerTest` | DONE |
| S5 | Архивирование медиаплана | `Integration/Command/ArchiveFileHandlerTest` | DONE |
| S6 | Удаление медиаплана | `Integration/Command/DeleteFileHandlerTest` | DONE |
| S7 | Просмотр деталей медиаплана | `Integration/Query/GetFileDetailHandlerTest` | DONE |
| M1 | `MediaFile` — переходы статусов | `Unit/Entity/MediaFileTest` | DONE |
| M2 | `MediaFileStatus::isRetryable()` | `Unit/Enum/MediaFileStatusTest` | DONE |
| M3 | `ExcelParser::parse()` | `Unit/Service/ExcelParserTest` | DONE |
| S8 | Эмбеддинги строк файла | `Integration/MessageHandler/EmbedFileHandlerTest` | DONE |
| S9 | RAG similarity search | `Integration/Service/RagServiceTest` | DONE |
| M4 | `InputGuardService` — длина, injection паттерны | `Unit/Service/InputGuardServiceTest` | DONE |
| M5 | `OutputGuardService` — JSON схема, fallback, PII | `Unit/Service/OutputGuardServiceTest` | DONE |
| M6 | `PiiMaskingService` — email, телефон, карта, паспорт, ФИО | `Unit/Service/PiiMaskingServiceTest` | DONE |
| M7 | `ChatToolsService` — определения tools, execute dispatch | `Unit/Service/ChatToolsServiceTest` | DONE |
