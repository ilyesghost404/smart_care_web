<?php

namespace App\Entity;

use App\Repository\UsersRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UsersRepository::class)]
#[ORM\Table(name: 'users')]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['email'], message: 'This email is already in use.')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    #[ORM\GeneratedValue]
    private ?int $id = null;

    #[ORM\Column(length: 150, unique: true)]
    #[Assert\NotBlank(message: 'L’adresse email est requise.')]
    #[Assert\Email(message: 'Veuillez saisir une adresse email valide.')]
    private ?string $email = null;

    #[ORM\Column(type: 'json')]
    private array $roles = [];

    #[ORM\Column(name: 'password_hash', length: 255)]
    private ?string $passwordHash = null;

    #[ORM\Column(name: 'first_name', length: 80)]
    #[Assert\NotBlank(message: 'Le prénom est requis.')]
    #[Assert\Length(min: 2, max: 80, minMessage: 'Le prénom doit faire au moins {{ limit }} caractères.')]
    private ?string $firstName = null;

    #[ORM\Column(name: 'last_name', length: 80)]
    #[Assert\NotBlank(message: 'Le nom est requis.')]
    #[Assert\Length(min: 2, max: 80, minMessage: 'Le nom doit faire au moins {{ limit }} caractères.')]
    private ?string $lastName = null;

    #[ORM\Column(length: 25, nullable: true)]
    #[Assert\Regex(pattern: '/^[24579][0-9]{7}$/', message: 'Veuillez saisir un numéro de téléphone tunisien valide (8 chiffres).')]
    private ?string $phone = null;

    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    private bool $active = true;

    #[ORM\Column(name: 'service_id', type: 'integer', nullable: true)]
    private ?int $serviceId = null;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'assigned_doctor_id', referencedColumnName: 'id', nullable: true)]
    private ?User $assignedDoctor = null;

    #[ORM\Column(name: 'created_at', type: 'datetime', options: ['default' => 'CURRENT_TIMESTAMP'])]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\Column(name: 'updated_at', type: 'datetime', options: ['default' => 'CURRENT_TIMESTAMP'])]
    private ?\DateTimeInterface $updatedAt = null;

    #[ORM\Column(name: 'face_descriptor', type: 'json', nullable: true)]
    private ?array $faceDescriptor = null;

    // --- Inverse Relations ---

    #[ORM\OneToOne(mappedBy: 'user', targetEntity: DoctorProfile::class, cascade: ['persist', 'remove'])]
    private ?DoctorProfile $doctorProfile = null;

    #[ORM\OneToOne(mappedBy: 'user', targetEntity: PatientRecord::class, cascade: ['persist', 'remove'])]
    private ?PatientRecord $patientRecord = null;

    // --- Clinical Relations (Patient) ---

    #[ORM\OneToMany(mappedBy: 'patient', targetEntity: Appointment::class)]
    private Collection $appointmentsAsPatient;

    #[ORM\OneToMany(mappedBy: 'patient', targetEntity: MedicalRecord::class)]
    private Collection $medicalRecords;

    #[ORM\OneToMany(mappedBy: 'patient', targetEntity: HealthJournal::class)]
    private Collection $healthJournals;

    #[ORM\OneToMany(mappedBy: 'patient', targetEntity: Document::class)]
    private Collection $documents;

    #[ORM\OneToMany(mappedBy: 'patient', targetEntity: Prescription::class)]
    private Collection $prescriptions;

    #[ORM\OneToMany(mappedBy: 'patient', targetEntity: AiAlert::class)]
    private Collection $aiAlerts;

    // --- Clinical Relations (Doctor) ---

    #[ORM\OneToMany(mappedBy: 'doctor', targetEntity: Appointment::class)]
    private Collection $appointmentsAsDoctor;

    #[ORM\OneToMany(mappedBy: 'doctor', targetEntity: MedicalRecord::class)]
    private Collection $medicalRecordsAuthored;

    #[ORM\OneToMany(mappedBy: 'doctor', targetEntity: Prescription::class)]
    private Collection $prescriptionsAuthored;

    #[ORM\OneToMany(mappedBy: 'uploadedBy', targetEntity: Document::class)]
    private Collection $documentsUploaded;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();

        $this->appointmentsAsPatient = new ArrayCollection();
        $this->medicalRecords = new ArrayCollection();
        $this->healthJournals = new ArrayCollection();
        $this->documents = new ArrayCollection();
        $this->prescriptions = new ArrayCollection();
        $this->aiAlerts = new ArrayCollection();

        $this->appointmentsAsDoctor = new ArrayCollection();
        $this->medicalRecordsAuthored = new ArrayCollection();
        $this->prescriptionsAuthored = new ArrayCollection();
        $this->documentsUploaded = new ArrayCollection();
    }

    public function __toString(): string
    {
        return $this->getFullName();
    }

    // ---------------- CORE ----------------

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): ?string { return $this->email; }
    public function setEmail(string $email): static { $this->email = $email; return $this; }

    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = 'ROLE_USER';
        return array_unique($roles);
    }

    public function setRoles(array $roles): static
    {
        $this->roles = $roles;
        return $this;
    }

    public function getPassword(): ?string
    {
        return $this->passwordHash;
    }
    public function setPasswordHash(string $passwordHash): static
    {
        $this->passwordHash = $passwordHash;
        return $this;
    }

    public function getUserIdentifier(): string
    {
        return (string) $this->email;
    }

    public function eraseCredentials(): void {}

    // ---------------- ASSIGNED DOCTOR ----------------

    public function getAssignedDoctor(): ?User
    {
        return $this->assignedDoctor;
    }

    public function setAssignedDoctor(?User $assignedDoctor): static
    {
        $this->assignedDoctor = $assignedDoctor;
        return $this;
    }

    // ---------------- FULL NAME ----------------

    public function getFullName(): string
    {
        return trim($this->firstName . ' ' . $this->lastName);
    }

    // ---------------- GETTERS / SETTERS ----------------

    public function getFirstName(): ?string { return $this->firstName; }
    public function setFirstName(string $firstName): static { $this->firstName = $firstName; return $this; }

    public function getLastName(): ?string { return $this->lastName; }
    public function setLastName(string $lastName): static { $this->lastName = $lastName; return $this; }

    public function getPhone(): ?string { return $this->phone; }
    public function setPhone(?string $phone): static { $this->phone = $phone; return $this; }

    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): static { $this->active = $active; return $this; }

    public function getServiceId(): ?int { return $this->serviceId; }
    public function setServiceId(?int $serviceId): static { $this->serviceId = $serviceId; return $this; }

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

    public function getFaceDescriptor(): ?array
    {
        return $this->faceDescriptor;
    }

    public function setFaceDescriptor(?array $faceDescriptor): static
    {
        $this->faceDescriptor = $faceDescriptor;
        return $this;
    }

    // --- Relations (kept as-is) ---

    public function getDoctorProfile(): ?DoctorProfile { return $this->doctorProfile; }
    public function setDoctorProfile(?DoctorProfile $doctorProfile): static {
        if ($doctorProfile !== null && $doctorProfile->getUser() !== $this) {
            $doctorProfile->setUser($this);
        }
        $this->doctorProfile = $doctorProfile;
        return $this;
    }

    public function getPatientRecord(): ?PatientRecord { return $this->patientRecord; }
    public function setPatientRecord(?PatientRecord $patientRecord): static {
        if ($patientRecord !== null && $patientRecord->getUser() !== $this) {
            $patientRecord->setUser($this);
        }
        $this->patientRecord = $patientRecord;
        return $this;
    }

    // --- Helper ---
    public function hasRole(string $role): bool
    {
        return in_array($role, $this->getRoles(), true);
    }
}