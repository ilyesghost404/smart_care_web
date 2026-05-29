<?php

namespace App\Entity;

use App\Repository\DocumentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DocumentRepository::class)]
#[ORM\Table(name: 'documents')]
#[ORM\HasLifecycleCallbacks]
class Document
{
    public const STATUS_UPLOADED = 'UPLOADED';
    public const STATUS_CLASSIFIED = 'CLASSIFIED';
    public const STATUS_REVIEWED = 'REVIEWED';

    public const STATUSES = [
        'Uploaded'   => self::STATUS_UPLOADED,
        'Classified' => self::STATUS_CLASSIFIED,
        'Reviewed'   => self::STATUS_REVIEWED,
    ];

    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    #[ORM\GeneratedValue]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'documents')]
    #[ORM\JoinColumn(name: 'patient_id', referencedColumnName: 'id', nullable: false)]
    private ?User $patient = null;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'documentsUploaded')]
    #[ORM\JoinColumn(name: 'uploaded_by', referencedColumnName: 'id', nullable: true)]
    private ?User $uploadedBy = null;

    #[ORM\Column(name: 'file_name', type: Types::STRING, length: 255)]
    private ?string $fileName = null;

    #[ORM\Column(name: 'file_path', type: Types::STRING, length: 255)]
    private ?string $filePath = null;

    #[ORM\Column(name: 'mime_type', type: Types::STRING, length: 100, nullable: true)]
    private ?string $mimeType = null;

    #[ORM\Column(type: Types::STRING, length: 50, nullable: true)]
    private ?string $status = self::STATUS_UPLOADED;

    #[ORM\Column(name: 'ai_category', type: Types::STRING, length: 50, nullable: true)]
    private ?string $aiCategory = null;

    #[ORM\Column(name: 'ai_confidence', type: Types::DECIMAL, precision: 5, scale: 2, nullable: true)]
    private ?string $aiConfidence = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_MUTABLE)]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $updatedAt = null;

    #[ORM\PrePersist]
    public function setCreatedAtValue(): void
    {
        $this->createdAt = new \DateTime();
    }

    #[ORM\PreUpdate]
    public function setUpdatedAtValue(): void
    {
        $this->updatedAt = new \DateTime();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPatient(): ?User { return $this->patient; }
    public function setPatient(?User $patient): static { $this->patient = $patient; return $this; }

    public function getUploadedBy(): ?User { return $this->uploadedBy; }
    public function setUploadedBy(?User $uploadedBy): static { $this->uploadedBy = $uploadedBy; return $this; }

    public function getFileName(): ?string
    {
        return $this->fileName;
    }

    public function setFileName(string $fileName): static
    {
        $this->fileName = $fileName;
        return $this;
    }

    public function getFilePath(): ?string
    {
        return $this->filePath;
    }

    public function setFilePath(string $filePath): static
    {
        $this->filePath = $filePath;
        return $this;
    }

    public function getMimeType(): ?string
    {
        return $this->mimeType;
    }

    public function setMimeType(?string $mimeType): static
    {
        $this->mimeType = $mimeType;
        return $this;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    public function setStatus(?string $status): static
    {
        $this->status = $status;
        return $this;
    }

    public function getAiCategory(): ?string
    {
        return $this->aiCategory;
    }

    public function setAiCategory(?string $aiCategory): static
    {
        $this->aiCategory = $aiCategory;
        return $this;
    }

    public function getAiConfidence(): ?string
    {
        return $this->aiConfidence;
    }

    public function setAiConfidence(?string $aiConfidence): static
    {
        $this->aiConfidence = $aiConfidence;
        return $this;
    }

    public function getCreatedAt(): ?\DateTimeInterface
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeInterface $createdAt): static
    {
        $this->createdAt = $createdAt;
        return $this;
    }

    public function getUpdatedAt(): ?\DateTimeInterface
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(?\DateTimeInterface $updatedAt): static
    {
        $this->updatedAt = $updatedAt;
        return $this;
    }
}
