<?php

namespace App\Entity;

use App\Repository\DoctorAnalyticsRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DoctorAnalyticsRepository::class)]
#[ORM\Table(name: 'doctor_analytics')]
class DoctorAnalytics
{
    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    #[ORM\GeneratedValue]
    private ?int $id = null;

    #[ORM\OneToOne(targetEntity: DoctorProfile::class, cascade: ['persist'])]
    #[ORM\JoinColumn(name: 'doctor_profile_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ?DoctorProfile $doctor = null;

    #[ORM\Column(name: 'trust_score', type: 'integer', options: ['default' => 100])]
    private int $trustScore = 100;

    #[ORM\Column(name: 'attendance_rate', type: 'float', options: ['default' => 100.0])]
    private float $attendanceRate = 100.0;

    #[ORM\Column(name: 'completion_rate', type: 'float', options: ['default' => 100.0])]
    private float $completionRate = 100.0;

    #[ORM\Column(name: 'cancellation_rate', type: 'float', options: ['default' => 0.0])]
    private float $cancellationRate = 0.0;

    #[ORM\Column(name: 'activity_score', type: 'integer', options: ['default' => 100])]
    private int $activityScore = 100;

    /** @var array<string, mixed> List of flags or suspicious alerts */
    #[ORM\Column(name: 'suspicious_activity', type: 'json', nullable: true)]
    private ?array $suspiciousActivity = [];

    #[ORM\Column(name: 'last_analyzed_at', type: 'datetime')]
    private ?\DateTimeInterface $lastAnalyzedAt = null;

    public function __construct()
    {
        $this->lastAnalyzedAt = new \DateTime();
        $this->suspiciousActivity = [];
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDoctor(): ?DoctorProfile
    {
        return $this->doctor;
    }

    public function setDoctor(?DoctorProfile $doctor): static
    {
        $this->doctor = $doctor;
        return $this;
    }

    public function getTrustScore(): int
    {
        return $this->trustScore;
    }

    public function setTrustScore(int $trustScore): static
    {
        $this->trustScore = max(0, min(100, $trustScore));
        return $this;
    }

    public function getAttendanceRate(): float
    {
        return $this->attendanceRate;
    }

    public function setAttendanceRate(float $rate): static
    {
        $this->attendanceRate = max(0.0, min(100.0, $rate));
        return $this;
    }

    public function getCompletionRate(): float
    {
        return $this->completionRate;
    }

    public function setCompletionRate(float $rate): static
    {
        $this->completionRate = max(0.0, min(100.0, $rate));
        return $this;
    }

    public function getCancellationRate(): float
    {
        return $this->cancellationRate;
    }

    public function setCancellationRate(float $rate): static
    {
        $this->cancellationRate = max(0.0, min(100.0, $rate));
        return $this;
    }

    public function getActivityScore(): int
    {
        return $this->activityScore;
    }

    public function setActivityScore(int $score): static
    {
        $this->activityScore = max(0, min(100, $score));
        return $this;
    }

    public function getSuspiciousActivity(): ?array
    {
        return $this->suspiciousActivity ?? [];
    }

    public function setSuspiciousActivity(?array $activities): static
    {
        $this->suspiciousActivity = $activities;
        return $this;
    }

    public function getLastAnalyzedAt(): ?\DateTimeInterface
    {
        return $this->lastAnalyzedAt;
    }

    public function setLastAnalyzedAt(\DateTimeInterface $lastAnalyzedAt): static
    {
        $this->lastAnalyzedAt = $lastAnalyzedAt;
        return $this;
    }

    public function getRiskLevel(): string
    {
        if ($this->trustScore >= 80) {
            return 'LOW';
        }
        if ($this->trustScore >= 50) {
            return 'MEDIUM';
        }
        return 'HIGH';
    }

    public function getRiskColor(): string
    {
        if ($this->trustScore >= 80) {
            return 'success'; // Green 🟢
        }
        if ($this->trustScore >= 50) {
            return 'warning'; // Orange 🟠
        }
        return 'danger'; // Red 🔴
    }

    public function getTrustScoreColor(): string
    {
        if ($this->trustScore >= 80) return '#10b981';
        if ($this->trustScore >= 50) return '#f59e0b';
        return '#ef4444';
    }
}
