# Infrastructure Architecture

## Container Diagram

```mermaid
graph TD
    Browser["Browser\n(Vue 3)"]

    subgraph Docker Compose ["Docker Compose — phoenix"]
        Nginx["phoenix-nginx\n:8090"]
        Vue["phoenix-vue\n:5173 (dev)"]
        PHP["phoenix-php-fpm\n(Symfony 8 / API Platform 4)"]
        Worker["phoenix-worker\n(messenger:consume)"]
        Postgres["phoenix-postgres\n:5434\n(PostgreSQL + pgvector)"]
        Rabbit["phoenix-rabbitmq\n:5673 / :15673"]
        Redis["phoenix-redis\n:6380"]
    end

    S3["Яндекс S3\n(файлы Excel)"]
    OpenAI["OpenAI API\n(embeddings + chat)"]

    Browser -->|"HTTP :8090"| Nginx
    Nginx -->|"/api/*"| PHP
    Nginx -->|"/* (dev proxy)"| Vue

    PHP -->|"SQL + vector ops"| Postgres
    PHP -->|"publish messages"| Rabbit
    PHP -->|"GET/SET/DEL"| Redis
    PHP -->|"upload/download"| S3
    PHP -->|"embed + chat stream"| OpenAI

    Worker -->|"consume file.uploaded\nconsume file.embed"| Rabbit
    Worker -->|"INSERT rows/embeddings"| Postgres
    Worker -->|"SET status"| Redis
    Worker -->|"download xlsx"| S3
    Worker -->|"POST /embeddings"| OpenAI
```

## Ports

| Container | Host Port | Purpose |
|---|---|---|
| `phoenix-nginx` | 8090 | main entry point |
| `phoenix-vue` | 5173 | Vite dev server (hot reload) |
| `phoenix-postgres` | 5434 | DB access from host |
| `phoenix-rabbitmq` | 5673 | AMQP |
| `phoenix-rabbitmq` | 15673 | Management UI |
| `phoenix-redis` | 6380 | Redis CLI from host |

## Message Queues

| Queue | Producer | Consumer | Payload |
|---|---|---|---|
| `file.uploaded` | php-fpm | worker | `{fileId}` |
| `file.embed` | worker | worker | `{fileId}` |

## Redis Keys

| Key | TTL | Value |
|---|---|---|
| `file:status:{id}` | until invalidated | `pending\|parsed\|indexing\|ready` |
| `rag:{hash}` | 10 min | top-20 rows JSON |
| `dashboard:totals` | until new file | aggregated KPIs |
| `schema:columns` | until new file | columns per team |
