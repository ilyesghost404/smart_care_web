<?php

namespace App\Entity;

use App\Repository\AppointmentRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: AppointmentRepository::class)]
#[ORM\Table(name: 'appointments')]
#[ORM\HasLifecycleCallbacks]
class Appointment
{
    public const STATUS_PENDING   = 'pending';
    public const STATUS_DOCTOR_VERIFIED = 'doctor_verified';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_NO_SHOW   = 'no_show';

    public const STATUSES = [
        'Pending'           => self::STATUS_PENDING,
        'Vérifié (Médecin)' => self::STATUS_DOCTOR_VERIFIED,
        'Confirmed'         => self::STATUS_CONFIRMED,
        'Completed'         => self::STATUS_COMPLETED,
        'Cancelled'         => self::STATUS_CANCELLED,
        'No Show'           => self::STATUS_NO_SHOW,
    ];

    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    #[ORM\GeneratedValue]
    private ?int $id = null;

    // --- Relations ---

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'appointmentsAsPatient')]
    #[ORM\JoinColumn(name: 'patient_id', referencedColumnName: 'id', nullable: false)]
    #[Assert\NotNull(message: 'Veuillez sélectionner un patient.')]
    private ?User $patient = null;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'appointmentsAsDoctor')]
    #[ORM\JoinColumn(name: 'doctor_id', referencedColumnName: 'id', nullable: true)]
    private ?User $doctor = null;

    #[ORM\ManyToOne(targetEntity: Service::class)]
    #[ORM\JoinColumn(name: 'service_id', referencedColumnName: 'id', nullable: true)]
    private ?Service $service = null;

    // --- Fields ---

    #[ORM\Column(name: 'appointment_date', type: 'date')]
    #[Assert\NotNull(message: 'La date du rendez-vous est requise.')]
    #[Assert\GreaterThanOrEqual('today', message: "Vous ne pouvez pas prendre de rendez-vous avant la date d'aujourd'hui.")]
    private ?\DateTimeInterface $appointmentDate = null;

    #[ORM\Column(name: 'appointment_time', type: 'time')]
    #[Assert\NotNull(message: 'L’heure du rendez-vous est requise.')]
    private ?\DateTimeInterface $appointmentTime = null;

    #[ORM\Column(length: 20, options: ['default' => 'pending'])]
    private string $status = self::STATUS_PENDING;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\Column(name: 'patient_name', length: 150, nullable: true)]
    private ?string $patientName = null;

    #[ORM\Column(name: 'patient_phone', length: 30, nullable: true)]
    #[Assert\Regex(pattern: '/^[24579][0-9]{7}$/', message: 'Veuillez saisir un numéro de téléphone tunisien valide (8 chiffres).')]
    private ?string $patientPhone = null;

    #[ORM\Column(name: 'created_at', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\Column(name: 'updated_at', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $updatedAt = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(min: 5, minMessage: 'La description doit faire au moins {{ limit }} caractères.')]
    private ?string $symptoms = null;

    #[ORM\Column(name: 'urgency_score', type: 'integer', options: ['default' => 0])]
    private int $urgencyScore = 0;

    #[ORM\Column(name: 'heart_rate', type: 'integer', nullable: true)]
    #[Assert\Range(min: 20, max: 300, notInRangeMessage: 'La valeur doit être comprise entre {{ min }} et {{ max }}.')]
    private ?int $heartRate = null;

    #[ORM\Column(name: 'respiratory_rate', type: 'integer', nullable: true)]
    #[Assert\Range(min: 4, max: 100, notInRangeMessage: 'La valeur doit être comprise entre {{ min }} et {{ max }}.')]
    private ?int $respiratoryRate = null;

    #[ORM\Column(name: 'systolic_bp', type: 'integer', nullable: true)]
    #[Assert\Range(min: 40, max: 250, notInRangeMessage: 'La valeur doit être comprise entre {{ min }} et {{ max }}.')]
    private ?int $systolicBp = null;

    #[ORM\Column(name: 'diastolic_bp', type: 'integer', nullable: true)]
    #[Assert\Range(min: 30, max: 150, notInRangeMessage: 'La valeur doit être comprise entre {{ min }} et {{ max }}.')]
    private ?int $diastolicBp = null;

    #[ORM\Column(name: 'spo2', type: 'integer', nullable: true)]
    #[Assert\Range(min: 0, max: 100, notInRangeMessage: 'La valeur doit être comprise entre {{ min }} et {{ max }}.')]
    private ?int $spo2 = null;

    #[ORM\Column(name: 'gcs', type: 'integer', nullable: true)]
    #[Assert\Range(min: 3, max: 15, notInRangeMessage: 'La valeur doit être comprise entre {{ min }} et {{ max }}.')]
    private ?int $gcs = null;

    #[ORM\Column(name: 'cancellation_risk_score', type: 'float', nullable: true)]
    private ?float $cancellationRiskScore = null;

    #[ORM\Column(name: 'risk_level', length: 20, nullable: true)]
    private ?string $riskLevel = null;

    #[ORM\Column(name: 'confirmation_sent', type: 'boolean', options: ['default' => false])]
    private bool $confirmationSent = false;

    #[ORM\Column(name: 'patient_confirmed', type: 'boolean', options: ['default' => false])]
    private bool $patientConfirmed = false;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
    }

    public function __toString(): string
    {
        $pName = $this->patient ? (string) $this->patient : 'N/A';
        $pDate = $this->appointmentDate ? $this->appointmentDate->format('Y-m-d') : '?';
        return $pName . ' — ' . $pDate;
    }

    // --- Getters / Setters ---

    public function getId(): ?int { return $this->id; }

    public function getPatient(): ?User { return $this->patient; }
    public function setPatient(?User $patient): static { $this->patient = $patient; return $this; }

    public function getDoctor(): ?User { return $this->doctor; }
    public function setDoctor(?User $doctor): static { $this->doctor = $doctor; return $this; }

    public function getService(): ?Service { return $this->service; }
    public function setService(?Service $service): static { $this->service = $service; return $this; }

    public function getAppointmentDate(): ?\DateTimeInterface { return $this->appointmentDate; }
    public function setAppointmentDate(?\DateTimeInterface $appointmentDate): static { $this->appointmentDate = $appointmentDate; return $this; }

    public function getAppointmentTime(): ?\DateTimeInterface { return $this->appointmentTime; }
    public function setAppointmentTime(?\DateTimeInterface $appointmentTime): static { $this->appointmentTime = $appointmentTime; return $this; }

    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): static { $this->status = $status; return $this; }

    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $description): static { $this->description = $description; return $this; }

    public function getPatientName(): ?string { return $this->patientName; }
    public function setPatientName(?string $patientName): static { $this->patientName = $patientName; return $this; }

    public function getPatientPhone(): ?string { return $this->patientPhone; }
    public function setPatientPhone(?string $patientPhone): static { $this->patientPhone = $patientPhone; return $this; }

    public function getCreatedAt(): ?\DateTimeInterface { return $this->createdAt; }
    public function setCreatedAt(?\DateTimeInterface $createdAt = null): static {
        $this->createdAt = $createdAt ?? new \DateTime();
        return $this;
    }

    public function getUpdatedAt(): ?\DateTimeInterface { return $this->updatedAt; }
    public function setUpdatedAt(?\DateTimeInterface $updatedAt = null): static {
        $this->updatedAt = $updatedAt ?? new \DateTime();
        return $this;
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new \DateTime();
    }

    // --- Helpers ---

    public function isPending(): bool { return $this->status === self::STATUS_PENDING; }
    public function isDoctorVerified(): bool { return $this->status === self::STATUS_DOCTOR_VERIFIED; }
    public function isConfirmed(): bool { return $this->status === self::STATUS_CONFIRMED; }
    public function isCompleted(): bool { return $this->status === self::STATUS_COMPLETED; }
    public function isCancelled(): bool { return $this->status === self::STATUS_CANCELLED; }

    public function getStatusLabel(): string
    {
        return array_search($this->status, self::STATUSES, true) ?: ucfirst($this->status);
    }

    public function getSymptoms(): ?string { return $this->symptoms; }
    public function setSymptoms(?string $symptoms): static { $this->symptoms = $symptoms; return $this; }

    public function getUrgencyScore(): int { return $this->urgencyScore; }
    public function setUrgencyScore(int $urgencyScore): static { $this->urgencyScore = $urgencyScore; return $this; }

    public function getHeartRate(): ?int { return $this->heartRate; }
    public function setHeartRate(?int $heartRate): static { $this->heartRate = $heartRate; return $this; }

    public function getRespiratoryRate(): ?int { return $this->respiratoryRate; }
    public function setRespiratoryRate(?int $respiratoryRate): static { $this->respiratoryRate = $respiratoryRate; return $this; }

    public function getSystolicBp(): ?int { return $this->systolicBp; }
    public function setSystolicBp(?int $systolicBp): static { $this->systolicBp = $systolicBp; return $this; }

    public function getDiastolicBp(): ?int { return $this->diastolicBp; }
    public function setDiastolicBp(?int $diastolicBp): static { $this->diastolicBp = $diastolicBp; return $this; }

    public function getSpo2(): ?int { return $this->spo2; }
    public function setSpo2(?int $spo2): static { $this->spo2 = $spo2; return $this; }

    public function getGcs(): ?int { return $this->gcs; }
    public function setGcs(?int $gcs): static { $this->gcs = $gcs; return $this; }

    public function getCancellationRiskScore(): ?float { return $this->cancellationRiskScore; }
    public function setCancellationRiskScore(?float $score): static { $this->cancellationRiskScore = $score; return $this; }

    public function getRiskLevel(): ?string { return $this->riskLevel; }
    public function setRiskLevel(?string $level): static { $this->riskLevel = $level; return $this; }

    public function isConfirmationSent(): bool { return $this->confirmationSent; }
    public function setConfirmationSent(bool $sent): static { $this->confirmationSent = $sent; return $this; }

    public function isPatientConfirmed(): bool { return $this->patientConfirmed; }
    public function setPatientConfirmed(bool $confirmed): static { $this->patientConfirmed = $confirmed; return $this; }

    public function isNoShow(): bool { return $this->status === self::STATUS_NO_SHOW; }

    public function getMap(): ?int
    {
        if ($this->systolicBp === null || $this->diastolicBp === null) return null;
        return (int) (($this->systolicBp + 2 * $this->diastolicBp) / 3);
    }

    public function getUrgencyLevel(): string
    {
        if ($this->urgencyScore >= 12) return 'Critique';
        if ($this->urgencyScore >= 6) return 'Modérée';
        return 'Stable';
    }

    public function getUrgencyColor(): string
    {
        if ($this->urgencyScore >= 12) return 'danger';
        if ($this->urgencyScore >= 6) return 'warning';
        return 'success';
    }
}
