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
    PHP->>PHP: INSERT media_files (status=pending)
    PHP->>Redis: SET file:status:{id} = pending
    PHP->>Rabbit: publish file.uploaded {fileId}
    PHP-->>Vue: 202 Accepted {id}

    loop polling каждые 2с
        Vue->>PHP: GET /api/files/{id}/status
        PHP->>Redis: GET file:status:{id}
        Redis-->>PHP: pending / parsed / ready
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
    Worker->>PHP: UPDATE media_files (status=ready)
    Worker->>Redis: SET file:status:{id} = ready

    Vue-->>User: статус = ready, файл активен
```

---

## Flow 2 — Chat (RAG + SSE)

```mermaid
sequenceDiagram
    actor User
    participant Vue
    participant PHP as Symfony (php-fpm)
    participant Redis
    participant OpenAI
    participant PG as PostgreSQL (pgvector)

    User->>Vue: вводит вопрос + фильтры (team, period)
    Vue->>PHP: POST /api/chat {question, filters}

    PHP->>PHP: hash(question + filters)
    PHP->>Redis: GET rag:{hash}

    alt cache HIT
        Redis-->>PHP: cached rows
    else cache MISS
        PHP->>OpenAI: POST /embeddings [question]
        OpenAI-->>PHP: vector[1536]
        PHP->>PG: SELECT TOP-20 WHERE vector <=> $q ORDER BY cosine
        PG-->>PHP: 20 релевантных строк
        PHP->>Redis: SET rag:{hash} TTL 10min
    end

    PHP->>PHP: serialize rows → system prompt
    PHP->>OpenAI: POST /chat/completions (stream=true)

    PHP-->>Vue: text/event-stream (SSE)

    loop SSE chunks
        OpenAI-->>PHP: chunk
        PHP-->>Vue: data: {"text": "..."}
        Vue-->>User: дописывает текст слово за словом
    end

    PHP-->>Vue: data: [DONE]
    Vue->>Vue: парсит JSON → рендерит карточки metrics/recommendation
    Vue-->>User: итоговый ответ с метриками
```
