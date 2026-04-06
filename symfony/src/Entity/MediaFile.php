<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\MediaFileStatus;
use App\Repository\MediaFileRepository;
use Carbon\CarbonImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: MediaFileRepository::class)]
#[ORM\Table(name: 'media_files')]
#[ORM\UniqueConstraint(name: 'uq_media_files_md5_hash', columns: ['md5_hash'])]
final class MediaFile
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: 'bigint')]
    private ?int $id = null;

    #[ORM\Column(name: 'name', type: 'text')]
    private string $name;

    #[ORM\Column(name: 's3_key', type: 'text')]
    private string $s3Key;

    #[ORM\Column(name: 'md5_hash', type: 'string', length: 32)]
    private string $md5Hash;

    #[ORM\Column(name: 'status', type: 'string', length: 20, enumType: MediaFileStatus::class, options: ['default' => 'queued'])]
    private MediaFileStatus $status = MediaFileStatus::QUEUED;

    #[ORM\Column(name: 'project', type: 'text', nullable: true)]
    private ?string $project = null;

    /** @var string[]|null */
    #[ORM\Column(name: 'columns', type: 'json', nullable: true)]
    private ?array $columns = null;

    #[ORM\Column(name: 'uploaded_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $uploadedAt;


    #[ORM\Column(name: 'rows_count', type: 'integer', nullable: true)]
    private ?int $rowsCount = null;

    #[ORM\Column(name: 'success_rows_count', type: 'integer', nullable: true)]
    private ?int $successRowsCount = null;

    #[ORM\Column(name: 'failed_rows_count', type: 'integer', nullable: true)]
    private ?int $failedRowsCount = null;

    #[ORM\Column(name: 'is_review_needed', type: 'boolean', options: ['default' => false])]
    private bool $isReviewNeeded = false;

    public function __construct(
        string $name,
        string $s3Key,
        string $md5Hash,
        ?string $project = null,
    ) {
        $this->name = $name;
        $this->s3Key = $s3Key;
        $this->md5Hash = $md5Hash;
        $this->project = $project;
        $this->uploadedAt = CarbonImmutable::now();
    }

    public function markAsQueued(): void
    {
        $this->status = MediaFileStatus::QUEUED;
        $this->rowsCount = null;
        $this->successRowsCount = null;
        $this->failedRowsCount = null;
    }

    public function markAsProcessing(): void
    {
        $this->status = MediaFileStatus::PROCESSING;
    }

    public function markAsActive(int $successRows, int $failedRows): void
    {
        $this->successRowsCount = $successRows;
        $this->failedRowsCount = $failedRows;
        $this->rowsCount = $successRows + $failedRows;
        $this->isReviewNeeded = $failedRows > 0;
        $this->status = $successRows === 0 ? MediaFileStatus::FAILED : MediaFileStatus::ACTIVE;
    }

    public function markAsFailed(): void
    {
        $this->status = MediaFileStatus::FAILED;
    }

    public function archive(): void
    {
        $this->status = MediaFileStatus::ARCHIVED;
    }

    public function restore(): void
    {
        $this->status = MediaFileStatus::ACTIVE;
    }

    public function clearReviewFlag(): void
    {
        $this->isReviewNeeded = false;
    }

    /** @param string[] $columns */
    public function setColumns(array $columns): void
    {
        $this->columns = $columns;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getS3Key(): string
    {
        return $this->s3Key;
    }

    public function getMd5Hash(): string
    {
        return $this->md5Hash;
    }

    public function getStatus(): MediaFileStatus
    {
        return $this->status;
    }

    public function getProject(): ?string
    {
        return $this->project;
    }

    /** @return string[]|null */
    public function getColumns(): ?array
    {
        return $this->columns;
    }

    public function getUploadedAt(): CarbonImmutable
    {
        return CarbonImmutable::instance($this->uploadedAt);
    }

    public function getRowsCount(): ?int
    {
        return $this->rowsCount;
    }

    public function getSuccessRowsCount(): ?int
    {
        return $this->successRowsCount;
    }

    public function getFailedRowsCount(): ?int
    {
        return $this->failedRowsCount;
    }

    public function isReviewNeeded(): bool
    {
        return $this->isReviewNeeded;
    }


}
