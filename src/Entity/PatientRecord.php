<?php

namespace App\Entity;

use App\Repository\PatientRecordRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: PatientRecordRepository::class)]
#[ORM\Table(name: 'patient_profiles')]
#[ORM\HasLifecycleCallbacks]
class PatientRecord
{
    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    #[ORM\GeneratedValue]
    private ?int $id = null;

    // --- Owning side: each patient IS a user ---
    #[ORM\OneToOne(inversedBy: 'patientRecord', targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false)]
    #[Assert\NotNull(message: 'Veuillez sélectionner un utilisateur.')]
    private ?User $user = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 500, maxMessage: 'L’adresse ne peut pas dépasser {{ limit }} caractères.')]
    private ?string $address = null;

    #[ORM\Column(name: 'emergency_contact', length: 100, nullable: true)]
    #[Assert\Regex(pattern: '/^[24579][0-9]{7}$/', message: 'Veuillez saisir un numéro de téléphone tunisien valide (8 chiffres).')]
    private ?string $emergencyContact = null;

    #[ORM\Column(name: 'date_of_birth', type: 'date', nullable: true)]
    #[Assert\LessThan('today', message: "La date de naissance ne peut pas être dans le futur.")]
    private ?\DateTimeInterface $dateOfBirth = null;

    #[ORM\Column(name: 'blood_type', length: 5, nullable: true)]
    private ?string $bloodType = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $allergies = null;

    #[ORM\Column(name: 'created_at', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\Column(name: 'updated_at', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $updatedAt = null;

    // --- Inverse ManyToMany: patient has many doctors ---
    #[ORM\ManyToMany(targetEntity: DoctorProfile::class, mappedBy: 'patients')]
    private Collection $doctors;


    public function __construct()
    {
        $this->doctors = new ArrayCollection();
        $this->createdAt = new \DateTime();
    }

    public function __toString(): string
    {
        return $this->user ? $this->user->getFullName() : 'Unknown Patient';
    }

    // --- Getters / Setters ---

    public function getId(): ?int { return $this->id; }

    public function getUser(): ?User { return $this->user; }
    public function setUser(?User $user): static { $this->user = $user; return $this; }

    public function getAddress(): ?string { return $this->address; }
    public function setAddress(?string $address): static { $this->address = $address; return $this; }

    public function getEmergencyContact(): ?string { return $this->emergencyContact; }
    public function setEmergencyContact(?string $emergencyContact): static { $this->emergencyContact = $emergencyContact; return $this; }

    public function getDateOfBirth(): ?\DateTimeInterface { return $this->dateOfBirth; }
    public function setDateOfBirth(?\DateTimeInterface $dateOfBirth): static { $this->dateOfBirth = $dateOfBirth; return $this; }

    public function getBloodType(): ?string { return $this->bloodType; }
    public function setBloodType(?string $bloodType): static { $this->bloodType = $bloodType; return $this; }

    public function getAllergies(): ?string { return $this->allergies; }
    public function setAllergies(?string $allergies): static { $this->allergies = $allergies; return $this; }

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

    // --- Doctors (ManyToMany inverse) ---

    /** @return Collection<int, DoctorProfile> */
    public function getDoctors(): Collection { return $this->doctors; }

    public function addDoctor(DoctorProfile $doctor): static {
        if (!$this->doctors->contains($doctor)) {
            $this->doctors->add($doctor);
            $doctor->addPatient($this);
        }
        return $this;
    }

    public function removeDoctor(DoctorProfile $doctor): static {
        if ($this->doctors->removeElement($doctor)) {
            $doctor->removePatient($this);
        }
        return $this;
    }
}
