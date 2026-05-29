<?php

namespace App\Service;

use App\Entity\DoctorProfile;
use App\Entity\MedicalRecord;
use App\Entity\PatientRecord;
use App\Entity\Service;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

class PatientAssignmentService
{
    private EntityManagerInterface $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        $this->entityManager = $entityManager;
    }

    /**
     * Assigns a patient to a doctor and auto-creates PatientRecord + MedicalRecord if needed.
     *
     * @param User $patient The patient user
     * @param DoctorProfile $doctor The doctor profile
     * @param Service|null $service Optional service
     * @return PatientRecord The patient record
     */
    public function assignPatientToDoctor(User $patient, DoctorProfile $doctor, ?Service $service = null): PatientRecord
    {
        // 1. Create PatientRecord if it doesn't exist
        $patientRecord = $patient->getPatientRecord();
        if ($patientRecord === null) {
            $patientRecord = new PatientRecord();
            $patientRecord->setUser($patient);
            $patient->setPatientRecord($patientRecord);
            $this->entityManager->persist($patientRecord);
        }

        // 2. Add doctor to patient if not already assigned
        if (!$patientRecord->getDoctors()->contains($doctor)) {
            $patientRecord->addDoctor($doctor);
        }

        // 3. Create a MedicalRecord if it doesn't exist for this doctor
        $medicalRecord = null;
        foreach ($patient->getMedicalRecords() as $record) {
            if ($record->getDoctor() === $doctor->getUser()) {
                $medicalRecord = $record;
                break;
            }
        }

        if ($medicalRecord === null) {
            $medicalRecord = new MedicalRecord();
            $medicalRecord->setPatient($patient);
            $medicalRecord->setDoctor($doctor->getUser());
            $medicalRecord->setDiagnosis(null);
            $medicalRecord->setNotes('Fiche créée automatiquement lors de l\'assignation du patient au service.');
            $this->entityManager->persist($medicalRecord);
        }

        // 4. Persist and flush
        $this->entityManager->persist($patientRecord);
        $this->entityManager->flush();

        return $patientRecord;
    }

    /**
     * Unassign a patient from a doctor
     */
    public function unassignPatientFromDoctor(User $patient, DoctorProfile $doctor): void
    {
        $patientRecord = $patient->getPatientRecord();
        if ($patientRecord && $patientRecord->getDoctors()->contains($doctor)) {
            $patientRecord->removeDoctor($doctor);
            $this->entityManager->flush();
        }
    }
}
