
<h1 align="center">Phoenix — Mediaplan RAG </h1>
  <h3 align="center">Инструмент для агрегации медиапланов и анализа через векторный поиск и LLM-чат</h3>

![image1](https://github.com/WSG434/mediaplan-rag/blob/master/docs/github-images/1.jpg?raw=true&#41;)
![image2](https://github.com/WSG434/mediaplan-rag/blob/master/docs/github-images/2.jpg?raw=true&#41;)
![image3](https://github.com/WSG434/mediaplan-rag/blob/master/docs/github-images/3.jpg?raw=true&#41;)
![image4](https://github.com/WSG434/mediaplan-rag/blob/master/docs/github-images/4.jpg?raw=true&#41;)

---

**Проблема:** Аналитики тратят часы на ручной анализ 10+ Excel-файлов медиапланов разных команд

**Решение:** Единая платформа загрузки медиапланов с LLM-чатом — вопрос на естественном языке возвращает агрегированный ответ с метриками и рекомендацией за < 15 с

**Бизнес-эффект:** Аналитик получает ответ в рамках одного интерфейса вместо открытия N файлов; время на ad-hoc запрос сокращается с часов до секунд; ретроспективный анализ на исторических данных (конкретная дата, канал, бюджетный диапазон)

---

## Инфраструктура

**Стек:** PHP, Symfony 8 · Vue 3 · PostgreSQL 18 + pgvector · Redis · RabbitMQ · Яндекс S3 · OpenAI

**Ресурсы (1 сервер):** ~2.5 vCPU · ~2.2 GB RAM · ~10 GB/год storage

**Стоимость / мес:** ~$25–35 (VPS $20–30 + S3 < $1 + OpenAI < $1)

---

## Функциональные требования

1. Загружать xlsx / xls / csv, дедуплицировать по MD5, парсить в строки БД, индексировать векторами.
2. Искать по строкам полнотекстово (кириллица) и фильтровать по проекту, колонкам, числовым диапазонам.
3. Отвечать на вопросы через agentic loop: LLM выбирает инструменты (RAG / агрегат / метаданные), формирует структурированный ответ.
4. Маскировать PII в ответах (email, RU телефон, паспорт, ФИО) до отдачи клиенту.

---

## Нефункциональные требования

*   **Нагрузка:** DAU ~50-100 пользователей; средний RPS < 1 (редкие, но тяжелые запросы).
*   **Производительность:** Инструментальный ответ (поиск/фильтры) < 200 мс; генеративный ответ (LLM) < 15 сек.
*   **Отказоустойчивость:** SLA 99.0%; автоматический перезапуск упавших задач парсинга.
*   **Лимиты:** Макс. 3 итерации агента на вопрос; макс. 2000 символов в запросе.

---

## Документация

- [User flows](docs/flows/user-flows.md) — пользовательские сценарии; sequence diagrams: загрузка файла и RAG-чат
- [Схема БД](docs/db/erd.md) — сущности, индексы
- [OpenAPI spec](docs/api/openapi.yaml) — контракт REST эндпоинтов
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
- 60+ тестов (unit + integration)