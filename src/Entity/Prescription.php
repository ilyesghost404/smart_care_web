<?php

namespace App\Entity;

use App\Repository\PrescriptionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: PrescriptionRepository::class)]
#[ORM\Table(name: 'prescriptions')]
#[ORM\HasLifecycleCallbacks]
class Prescription
{
    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    #[ORM\GeneratedValue]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: MedicalRecord::class, inversedBy: 'prescriptions')]
    #[ORM\JoinColumn(name: 'medical_record_id', referencedColumnName: 'id', nullable: true)]
    private ?MedicalRecord $medicalRecord = null;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'prescriptionsAuthored')]
    #[ORM\JoinColumn(name: 'doctor_id', referencedColumnName: 'id', nullable: false)]
    private ?User $doctor = null;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'prescriptions')]
    #[ORM\JoinColumn(name: 'patient_id', referencedColumnName: 'id', nullable: false)]
    private ?User $patient = null;

    #[ORM\Column(type: Types::STRING, length: 200)]
    private ?string $medication = null;

    #[ORM\Column(type: Types::STRING, length: 100, nullable: true)]
    private ?string $dosage = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $instructions = null;

    #[ORM\Column(name: 'issued_at', type: Types::DATETIME_MUTABLE)]
    private ?\DateTimeInterface $issuedAt = null;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $updatedAt = null;

    public function __construct()
    {
        $this->issuedAt = new \DateTime();
    }

    #[ORM\PrePersist]
    public function setIssuedAtValue(): void
    {
        $this->issuedAt = new \DateTime();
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

    public function getMedicalRecord(): ?MedicalRecord
    {
        return $this->medicalRecord;
    }

    public function setMedicalRecord(?MedicalRecord $medicalRecord): static
    {
        $this->medicalRecord = $medicalRecord;
        return $this;
    }

    public function getDoctor(): ?User { return $this->doctor; }
    public function setDoctor(?User $doctor): static { $this->doctor = $doctor; return $this; }

    public function getPatient(): ?User { return $this->patient; }
    public function setPatient(?User $patient): static { $this->patient = $patient; return $this; }

    public function getMedication(): ?string
    {
        return $this->medication;
    }

    public function setMedication(string $medication): static
    {
        $this->medication = $medication;
        return $this;
    }

    public function getDosage(): ?string
    {
        return $this->dosage;
    }

    public function setDosage(?string $dosage): static
    {
        $this->dosage = $dosage;
        return $this;
    }

    public function getInstructions(): ?string
    {
        return $this->instructions;
    }

    public function setInstructions(?string $instructions): static
    {
        $this->instructions = $instructions;
        return $this;
    }

    public function getIssuedAt(): ?\DateTimeInterface
    {
        return $this->issuedAt;
    }

    public function setIssuedAt(\DateTimeInterface $issuedAt): static
    {
        $this->issuedAt = $issuedAt;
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
