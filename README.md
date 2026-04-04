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
- [Инфраструктура — контейнеры и зависимости](docs/infra/architecture.md) — container diagram, порты, очереди, Redis-ключи

### База данных
- [ERD — схема таблиц](docs/db/erd.md) — `media_files`, `media_rows`, индексы

### API
- [OpenAPI spec](docs/api/openapi.yaml) — контракт REST эндпоинтов
- GraphQL schema — генерируется автоматически API Platform, доступна на `/api/graphql`

### Пользовательские сценарии
- [User flows](docs/flows/user-flows.md) — sequence diagrams: загрузка файла и RAG-чат

### Инструкции по реализации
- [Manual — пошаговые инструкции](docs/manual.md) — что делать руками, зачем и почему так

### Настройка окружения
- [Команды для воспроизведения скелетонов](setup.md)
- [Шаблоны .env файлов](env.md)

---

## Этапы реализации

| Этап | Описание | Статус |
|---|---|---|
| 1 | Инфраструктура — Docker, Symfony skeleton, Vue skeleton | ✅ Готово |
| 2 | Схема БД — Entity, миграции, pgvector | ✅ Готово |
| 3 | Загрузка файлов — S3, парсинг Excel, Redis статус | 🔲 |
| 4 | Эмбеддинги — OpenAI, pgvector HNSW, similarity search | 🔲 |
| 5 | RAG чат — SSE стриминг, ContextBuilder, карточки | 🔲 |
| 6 | Таблица и дашборд — GraphQL, фильтры, Chart.js | 🔲 |

Детали каждого этапа — в [general-plan.md](general-plan.md#этапы-реализации).
