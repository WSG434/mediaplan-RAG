<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\MediaRowRepository;
use Carbon\CarbonImmutable;
use Doctrine\ORM\Mapping as ORM;
use Pgvector\Vector;

#[ORM\Entity(repositoryClass: MediaRowRepository::class)]
#[ORM\Table(name: 'media_rows')]
#[ORM\Index(name: 'idx_media_rows_file_id', columns: ['file_id'])]
final class MediaRow
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: 'bigint')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: MediaFile::class)]
    #[ORM\JoinColumn(name: 'file_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private MediaFile $file;

    /** @var array<string, mixed> */
    #[ORM\Column(name: 'data', type: 'json')]
    private array $data = [];

    #[ORM\Column(name: 'vector', type: 'vector', length: 1536, nullable: true)]
    private ?Vector $vector = null;

    #[ORM\Column(name: 'created_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $createdAt;

    /** @param array<string, mixed> $data */
    public function __construct(MediaFile $file, array $data)
    {
        $this->file = $file;
        $this->data = $data;
        $this->createdAt = CarbonImmutable::now();
    }

    /** @param float[] $floats */
    public function setVector(array $floats): void
    {
        $this->vector = new Vector($floats);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFile(): MediaFile
    {
        return $this->file;
    }

    /** @return array<string, mixed> */
    public function getData(): array
    {
        return $this->data;
    }

    public function getVector(): ?Vector
    {
        return $this->vector;
    }

    public function getCreatedAt(): CarbonImmutable
    {
        return CarbonImmutable::instance($this->createdAt);
    }
}
