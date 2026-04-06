# Phoenix — Mediaplan RAG

Инструмент для анализа медиапланов через векторный поиск и LLM-чат.  
Загружаешь Excel → задаёшь вопросы → получаешь аналитику с рекомендациями.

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
| API docs (Swagger) | http://localhost:8090/api/docs |
| GraphQL Playground | http://localhost:8090/api/graphql |
| RabbitMQ UI | http://localhost:15673 |

---

## Стек

| Слой | Технология |
|---|---|
| Фронтенд | Vue 3 + Vite + Pinia |
| Бэкенд | Symfony 8 + API Platform 4 |
| API | REST (OpenAPI 3.x) + GraphQL |
| Async | Symfony Messenger + RabbitMQ |
| БД | PostgreSQL 18 + pgvector |
| Кэш | Redis |
| Хранилище | Яндекс S3 |
| LLM / Embeddings | OpenAI gpt-4o-mini / text-embedding-3-small |

---

## Документация

### Архитектура и инфраструктура
- [Общий план реализации](general-plan.md) — стек, флоу, этапы
- [ERD — схема таблиц](docs/db/erd.md) — База данных

### API
- [OpenAPI spec](docs/api/openapi.yaml) — контракт REST эндпоинтов
- GraphQL schema — генерируется автоматически API Platform, доступна на `/api/graphql`

### Пользовательские сценарии
- [User flows](docs/flows/user-flows.md) — sequence diagrams: загрузка файла и RAG-чат
- [Список тестируемых сценариев](symfony/rules/QAList.md) — сценарии, методы, статус покрытия

---

## Этапы реализации

| Этап | Описание | Статус |
|---|---|---|
| 1 | Инфраструктура — Docker, Symfony skeleton, Vue skeleton | ✅ Готово |
| 2 | Схема БД — Entity, миграции, pgvector | ✅ Готово |
| 3 | Загрузка файлов — S3, парсинг Excel, CRUD, Redis, Vue | ✅ Готово |
| 4 | Тесты — PHPUnit, интеграционные + unit | ✅ Готово |
| 5 | Эмбеддинги — OpenAI, pgvector HNSW, similarity search | ✅ Готово |
| 6 | RAG чат — agentic tool loop, SSE, guards, PII masking | ✅ Готово |
| 7 | Таблица и дашборд — фильтры, Chart.js, cursor-пагинация | ✅ Готово |

Детали каждого этапа — в [general-plan.md](general-plan.md).

---

## Текущее состояние

**Что работает сейчас:**
- Загрузка xlsx/xls → S3 → парсинг → строки в БД → статус в Redis
- CRUD: retry, archive, delete с очисткой S3
- Vue: пароль-защита (localStorage), таблица файлов, polling статусов, модалка со строками и пагинацией
- Эмбеддинги строк через OpenAI → pgvector, similarity search
- RAG чат: agentic tool loop (до 3 раундов), карточки metrics/recommendation
- InputGuardService: max 2000 символов, защита от prompt injection
- OutputGuardService: валидация JSON схемы + PII masking (email, телефон, паспорт, ФИО)
- AggregationService: SUM/AVG/COUNT/MIN/MAX по колонкам media_rows с groupBy
- Dashboard: KPI-карточки + бар-чарт Chart.js + `GET /api/dashboard` (Redis кэш)
- TableView: динамические колонки из `/api/schema`, фильтр по командам, cursor-пагинация, горизонтальный скролл
- 15 тест-файлов (unit: 58 тестов, integration: требует контейнеров)

**API:**
```
POST   /api/files              — загрузка файла
GET    /api/files              — список файлов
GET    /api/files/{id}         — детали + строки (cursor-пагинация)
GET    /api/files/{id}/status  — статус из Redis/БД
POST   /api/files/{id}/retry   — повторная обработка (FAILED)
POST   /api/files/{id}/archive — архивирование (ACTIVE)
DELETE /api/files/{id}         — удаление + S3
GET    /api/schema             — колонки всех ACTIVE файлов по командам
GET    /api/dashboard          — KPI агрегаты по командам (Redis кэш)
GET    /api/rows               — строки всех ACTIVE файлов с фильтром team, cursor-пагинация
POST   /api/rag/query          — векторный поиск: TOP-20 строк по cosine similarity
POST   /api/chat               — RAG чат: agentic tool loop + SSE стриминг
```

**MVP готов.**
