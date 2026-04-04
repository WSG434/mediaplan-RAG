# Database Schema

```mermaid
erDiagram
    media_files {
        bigserial id PK
        varchar(255) name
        varchar(500) s3_key
        varchar(32) md5_hash "UNIQUE"
        varchar(20) status "queued|processing|active|archived|failed"
        varchar(100) team
        jsonb columns "['channel','budget','cpm',...]"
        timestamptz uploaded_at
        int rows_count
        int success_rows_count
        int failed_rows_count
        boolean is_review_needed "воркер ставит true если failed_rows_count > 0"
    }

    media_rows {
        bigserial id PK
        bigint file_id FK
        jsonb data "{channel: 'TikTok', budget: 95000, ...}"
        vector_1536 vector "HNSW cosine index, nullable"
        timestamptz created_at
    }

    media_files ||--o{ media_rows : "has"
```

## Indexes

| Table | Column | Type | Purpose |
|---|---|---|---|
| `media_files` | `md5_hash` | UNIQUE BTREE | дедупликация при загрузке |
| `media_rows` | `file_id` | BTREE | выборка строк по файлу |
| `media_rows` | `id` | BTREE | cursor-based пагинация |
| `media_rows` | `vector` | HNSW cosine (partial, WHERE vector IS NOT NULL) | similarity search |

## Notes

- `media_files.columns` — список колонок конкретного файла, заполняется при парсинге
- `media_rows.data` — структура зависит от файла, ключи соответствуют `columns`
- `media_rows.vector` — NULL до завершения индексации, заполняется воркером
- `media_files.rows_count` — денормализованный счётчик, не делаем `COUNT(*)` на каждый запрос
- Пагинация по `media_rows` — cursor-based через `id`, не OFFSET
- HNSW индекс partial (WHERE vector IS NOT NULL) — не индексируем NULL строки
