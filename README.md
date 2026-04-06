# Phoenix — Mediaplan RAG

Инструмент для анализа медиапланов через векторный поиск и LLM-чат.  
Загружаешь Excel/CSV → задаёшь вопросы → получаешь аналитику с рекомендациями.

---

## Быстрый старт

```bash
cd build
cp .env.example .env
docker compose up -d --build
```

| Сервис | URL |
|---|---|
| Приложение (Vue) | http://localhost:8090 |
| RabbitMQ UI | http://localhost:15673 |

---

## Стек

| Слой | Технология |
|---|---|
| Фронтенд | Vue 3 + Vite + Pinia |
| Бэкенд | Symfony 8 |
| API | REST |
| Async | Symfony Messenger + RabbitMQ |
| БД | PostgreSQL 18 + pgvector |
| Кэш | Redis |
| Хранилище | Яндекс S3 |
| LLM / Embeddings | OpenAI gpt-4o-mini / text-embedding-3-small |

---

## Документация

- [User flows](docs/flows/user-flows.md) — sequence diagrams: загрузка файла и RAG-чат
- [Список тестируемых сценариев](symfony/rules/QAList.md)
- [OpenAPI spec](docs/api/openapi.yaml) — контракт REST эндпоинтов
- [ERD](docs/db/erd.md) — схема таблиц
- [Общий план реализации](general-plan.md) — стек, флоу, этапы

---

## Этапы реализации

| Этап | Описание | Статус |
|---|---|---|
| 1 | Инфраструктура — Docker, Symfony skeleton, Vue skeleton | ✅ |
| 2 | Схема БД — Entity, миграции, pgvector | ✅ |
| 3 | Загрузка файлов — S3, парсинг Excel/CSV, CRUD, Redis, Vue | ✅ |
| 4 | Тесты — PHPUnit, интеграционные + unit | ✅ |
| 5 | Эмбеддинги — OpenAI, pgvector HNSW, similarity search | ✅ |
| 6 | RAG чат — agentic tool loop, SSE, guards, PII masking | ✅ |
| 7 | Таблица и дашборд — фильтры, сортировка, Chart.js | ✅ |

---

## Что работает

- Загрузка xlsx / xls / csv → S3 → парсинг → строки в БД → статус в Redis
- CRUD файлов: retry, archive, restore, delete (с очисткой S3)
- Дашборд: KPI-карточки + бар-чарт по проектам (Chart.js), Redis кэш
- Таблица: динамические колонки из `/api/schema`, полнотекстовый поиск с кириллицей, фильтры (текст + числовой диапазон) с пресетами, сортировка, infinite scroll
- Эмбеддинги строк через OpenAI → pgvector HNSW
- RAG чат: agentic tool loop до 3 раундов, карточки metrics/recommendation, SSE стриминг
- InputGuardService: max 2000 символов, защита от prompt injection
- OutputGuardService: валидация JSON схемы + PII masking (email, телефон, паспорт, ФИО)
- AggregationService: SUM/AVG/COUNT/MIN/MAX по колонкам с groupBy project/file
- Пароль-защита UI (localStorage)
- 60+ тестов (unit + integration)

---

## API

[OpenAPI spec](docs/api/openapi.yaml) — контракт REST эндпоинтов

```
POST   /api/files                — загрузка файла (xlsx / xls / csv)
GET    /api/files                — список файлов
GET    /api/files/{id}           — детали + строки (cursor-пагинация)
GET    /api/files/{id}/status    — статус из Redis
POST   /api/files/{id}/retry     — повторная обработка (failed)
PATCH  /api/files/{id}/archive   — архивировать (active)
POST   /api/files/{id}/restore   — восстановить из архива
DELETE /api/files/{id}           — удаление + S3

GET    /api/schema               — колонки всех active файлов по проектам (Redis кэш)
GET    /api/rows                 — строки с поиском, фильтрами, сортировкой, пагинацией
GET    /api/values               — уникальные значения колонки (для фильтров)
GET    /api/dashboard            — KPI агрегаты по проектам (Redis кэш)

POST   /api/rag/query            — векторный поиск: TOP-20 строк по cosine similarity
POST   /api/chat                 — RAG чат: agentic tool loop + SSE стриминг
```
