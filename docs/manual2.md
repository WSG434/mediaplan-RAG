# Manual — пошаговые инструкции

Живой документ: что делать, зачем и почему именно так.

---

## Этап 2 — Схема БД

### Шаг 1. Установить pgvector PHP-пакет

```bash
docker compose exec php-fpm composer require pgvector/pgvector
```

**Зачем:** Doctrine не знает тип `vector(1536)` из коробки.  
Пакет `pgvector/pgvector` регистрирует кастомный Doctrine-тип `vector`,  
который маппит PHP-массив float[] ↔ PostgreSQL `vector(1536)`.

---

### Шаг 2. Зарегистрировать тип в Doctrine

В `symfony/config/packages/doctrine.yaml` добавить в секцию `dbal`:

```yaml
doctrine:
    dbal:
        url: '%env(resolve:DATABASE_URL)%'
        types:
            vector: Pgvector\Doctrine\VectorType
```

**Зачем:** Doctrine должен знать, как сериализовать/десериализовать `vector` при INSERT/SELECT.  
Без этого шага Entity с полем `vector` не заработает.

---

### Шаг 3. Создать Entity MediaFile

Файл: `symfony/src/Entity/MediaFile.php`

```php
<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'media_files')]
class MediaFile
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: 'bigint')]
    public ?int $id = null;

    #[ORM\Column(name: 'name', type: 'string', length: 255)]
    public string $name;

    #[ORM\Column(name: 's3_key', type: 'string', length: 500)]
    public string $s3Key;

    #[ORM\Column(name: 'md5_hash', type: 'string', length: 32, unique: true)]
    public string $md5Hash;

    #[ORM\Column(name: 'status', type: 'string', length: 20, options: ['default' => 'pending'])]
    public string $status = 'pending';

    #[ORM\Column(name: 'team', type: 'string', length: 100, nullable: true)]
    public ?string $team = null;

    #[ORM\Column(name: 'columns', type: 'json', nullable: true)]
    public ?array $columns = null;

    #[ORM\Column(name: 'uploaded_at', type: 'datetimetz_immutable')]
    public \DateTimeImmutable $uploadedAt;

    #[ORM\Column(name: 'rows_count', type: 'integer', nullable: true)]
    public ?int $rowsCount = null;

    public function __construct()
    {
        $this->uploadedAt = new \DateTimeImmutable();
    }
}
```

**Зачем:** `columns` — jsonb, хранит список колонок конкретного файла (`['channel', 'budget', ...]`).  
`rowsCount` — денормализованный счётчик, избегаем `COUNT(*)` на каждый запрос.  
`md5Hash unique` — не даём загрузить один файл дважды.

---

### Шаг 4. Создать Entity MediaRow

Файл: `symfony/src/Entity/MediaRow.php`

```php
<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'media_rows')]
#[ORM\Index(name: 'idx_media_rows_file_id', columns: ['file_id'])]
class MediaRow
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: 'bigint')]
    public ?int $id = null;

    #[ORM\ManyToOne(targetEntity: MediaFile::class)]
    #[ORM\JoinColumn(name: 'file_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    public MediaFile $file;

    #[ORM\Column(name: 'data', type: 'json')]
    public array $data = [];

    #[ORM\Column(name: 'created_at', type: 'datetimetz_immutable')]
    public \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }
}
```

**Зачем:** `data` — jsonb с произвольной структурой (зависит от конкретного Excel-файла).  
Индекс на `file_id` — для быстрой выборки строк конкретного файла.  
`id` — используется как cursor для пагинации (WHERE id > $last_cursor).

---

### Шаг 5. ~~Создать Entity Embedding~~ — не нужен

Вектор живёт прямо в `media_rows.vector`. Отдельная таблица `embeddings` удалена.

**Почему:** OneToOne JOIN на каждый similarity search — лишняя нагрузка без выгоды.  
`NULL` в поле `vector` означает "строка ещё не проиндексирована" — это чище, чем отсутствие строки в соседней таблице.

---

### Шаг 6. Написать миграцию вручную

**Почему вручную:** `doctrine:migrations:diff` не знает про `CREATE EXTENSION vector`  
и не умеет генерировать HNSW-индекс. Генерированная миграция будет неполной.

Создать файл: `symfony/migrations/Version20260404000001.php`

```php
<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260404000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create media_files, media_rows with pgvector';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE EXTENSION IF NOT EXISTS vector');

        $this->addSql('
            CREATE TABLE media_files (
                id                 BIGSERIAL PRIMARY KEY,
                name               TEXT         NOT NULL,
                s3_key             TEXT         NOT NULL,
                md5_hash           VARCHAR(32)  NOT NULL,
                status             VARCHAR(20)  NOT NULL DEFAULT \'queued\',
                team               TEXT,
                columns            JSONB,
                uploaded_at        TIMESTAMPTZ  NOT NULL DEFAULT NOW(),
                rows_count         INT,
                success_rows_count INT,
                failed_rows_count  INT,
                is_review_needed   BOOLEAN      NOT NULL DEFAULT FALSE,
                CONSTRAINT uq_media_files_md5   UNIQUE (md5_hash),
                CONSTRAINT chk_media_files_status CHECK (status IN (\'queued\',\'processing\',\'active\',\'archived\',\'failed\'))
            )
        ');

        $this->addSql('
            CREATE TABLE media_rows (
                id         BIGSERIAL PRIMARY KEY,
                file_id    BIGINT NOT NULL REFERENCES media_files(id) ON DELETE CASCADE,
                data       JSONB  NOT NULL,
                vector     vector(1536),
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
            )
        ');

        $this->addSql('CREATE INDEX idx_media_rows_file_id ON media_rows (file_id)');
        $this->addSql('CREATE INDEX idx_media_rows_vector ON media_rows USING hnsw (vector vector_cosine_ops) WHERE vector IS NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS media_rows');
        $this->addSql('DROP TABLE IF EXISTS media_files');
        $this->addSql('DROP EXTENSION IF EXISTS vector');
    }
}
```

---

### Шаг 7. Запустить миграцию

```bash
docker compose exec php-fpm php bin/console doctrine:migrations:migrate --no-interaction
```

**Проверить результат:**

```bash
docker compose exec phoenix-postgres psql -U app -d phoenix -c "\dt"
```

Должны появиться две таблицы: `media_files`, `media_rows`.

```bash
docker compose exec phoenix-postgres psql -U app -d phoenix -c "\dx"
```

Должно быть расширение `vector`.

---

### Шаг 8. Проверить что Doctrine видит Entity корректно

```bash
docker compose exec php-fpm php bin/console doctrine:schema:validate
```

Ожидаемый результат:
```
[Mapping]  OK - The mapping files are correct.
[Database] OK - The database schema is in sync with the mapping files.
```

Если видишь предупреждения про HNSW-индекс — это нормально, Doctrine его не понимает,  
но это не ошибка маппинга.

---

## Возможные проблемы

| Проблема | Решение |
|---|---|
| `Unknown database type vector` | Не добавлен тип в `doctrine.yaml` (шаг 2) |
| `could not open extension control file ... vector.control` | pgvector не установлен в PostgreSQL. Проверь Dockerfile — должен быть `postgresql-pgvector` |
| `SQLSTATE: 42704` при создании HNSW | pgvector версия < 0.5.0, HNSW добавлен в 0.5 |
| Миграция уже выполнена | `doctrine:migrations:status` — проверить статус |
