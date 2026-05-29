<?php

namespace App\Entity;

use App\Repository\DoctorProfileRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: DoctorProfileRepository::class)]
#[ORM\Table(name: 'doctor_profiles')]
#[ORM\HasLifecycleCallbacks]
class DoctorProfile
{
    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    #[ORM\GeneratedValue]
    private ?int $id = null;

    // --- Owning side: each doctor IS a user ---
    #[ORM\OneToOne(inversedBy: 'doctorProfile', targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false)]
    #[Assert\NotNull(message: 'Veuillez sélectionner un utilisateur.')]
    private ?User $user = null;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank(message: 'La spécialisation est requise.')]
    private ?string $specialization = null;

    #[ORM\Column(name: 'license_number', length: 100)]
    #[Assert\NotBlank(message: 'Le numéro de licence est requis.')]
    private ?string $licenseNumber = null;

    #[ORM\Column(name: 'created_at', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\Column(name: 'updated_at', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $updatedAt = null;

    // --- Doctor has many patients ---
    #[ORM\ManyToMany(targetEntity: PatientRecord::class, inversedBy: 'doctors')]
    #[ORM\JoinTable(name: 'patient_doctor',
        joinColumns: [new ORM\JoinColumn(name: 'doctor_id', referencedColumnName: 'id')],
        inverseJoinColumns: [new ORM\JoinColumn(name: 'patient_id', referencedColumnName: 'id')]
    )]
    private Collection $patients;

    // --- Doctor offers many services ---
    #[ORM\ManyToMany(targetEntity: Service::class)]
    #[ORM\JoinTable(name: 'doctor_services',
        joinColumns: [new ORM\JoinColumn(name: 'doctor_id', referencedColumnName: 'id')],
        inverseJoinColumns: [new ORM\JoinColumn(name: 'service_id', referencedColumnName: 'id')]
    )]
    private Collection $services;


    public function __construct()
    {
        $this->patients = new ArrayCollection();
        $this->services = new ArrayCollection();
        $this->createdAt = new \DateTime();
    }

    public function __toString(): string
    {
        $nameString = $this->user ? $this->user->getFullName() : 'Unknown';
        return 'Dr. ' . $nameString . ' (' . $this->specialization . ')';
    }

    // --- Getters / Setters ---

    public function getId(): ?int { return $this->id; }

    public function getUser(): ?User { return $this->user; }
    public function setUser(?User $user): static { $this->user = $user; return $this; }

    public function getSpecialization(): ?string { return $this->specialization; }
    public function setSpecialization(string $specialization): static { $this->specialization = $specialization; return $this; }

    public function getLicenseNumber(): ?string { return $this->licenseNumber; }
    public function setLicenseNumber(string $licenseNumber): static { $this->licenseNumber = $licenseNumber; return $this; }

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

    // --- Patients (ManyToMany) ---

    /** @return Collection<int, PatientRecord> */
    public function getPatients(): Collection { return $this->patients; }

    public function addPatient(PatientRecord $patient): static {
        if (!$this->patients->contains($patient)) {
            $this->patients->add($patient);
        }
        return $this;
    }

    public function removePatient(PatientRecord $patient): static {
        $this->patients->removeElement($patient);
        return $this;
    }

    // --- Services ---

    /** @return Collection<int, Service> */
    public function getServices(): Collection { return $this->services; }

    public function addService(Service $service): static {
        if (!$this->services->contains($service)) {
            $this->services->add($service);
        }
        return $this;
    }

    public function removeService(Service $service): static {
        $this->services->removeElement($service);
        return $this;
    }
}
