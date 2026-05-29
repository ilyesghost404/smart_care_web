<?php

namespace App\Command;

use App\Entity\User;
use App\Entity\Service;
use App\Entity\DoctorProfile;
use App\Entity\PatientRecord;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:seed-data',
    description: 'Seeds the database with initial users and roles',
)]
class SeedDataCommand extends Command
{
    private EntityManagerInterface $entityManager;
    private UserPasswordHasherInterface $passwordHasher;

    public function __construct(EntityManagerInterface $entityManager, UserPasswordHasherInterface $passwordHasher)
    {
        parent::__construct();
        $this->entityManager = $entityManager;
        $this->passwordHasher = $passwordHasher;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $io->title('Seeding Database...');

        // 1. Create Services
        $io->section('Creating Services');
        $services = [];
        $serviceData = [
            ['General Consultation', 'Routine health checkup', 20, 50.0],
            ['Cardiology', 'Heart related consultation', 30, 120.0],
            ['Pediatrics', 'Children health care', 25, 60.0],
        ];

        foreach ($serviceData as $data) {
            $service = new Service();
            $service->setName($data[0]);
            $service->setDescription($data[1]);
            $service->setDurationMinutes($data[2]);
            $service->setPrice($data[3]);
            $service->setActive(true);
            $service->setCreatedAt(new \DateTime());
            $service->setUpdatedAt(new \DateTime());
            $this->entityManager->persist($service);
            $services[] = $service;
        }

        // 2. Create Users
        $io->section('Creating Users');
        $users = [
            [
                'email' => 'admin@smartcare.com',
                'password' => 'admin123',
                'roles' => ['ROLE_ADMIN'],
                'firstName' => 'Jace',
                'lastName' => 'Admin'
            ],
            [
                'email' => 'doctor@smartcare.com',
                'password' => 'doctor123',
                'roles' => ['ROLE_DOCTOR'],
                'firstName' => 'Dr. John',
                'lastName' => 'Smith'
            ],
            [
                'email' => 'patient@smartcare.com',
                'password' => 'patient123',
                'roles' => ['ROLE_PATIENT'],
                'firstName' => 'John',
                'lastName' => 'Doe'
            ],
            [
                'email' => 'receptionist@smartcare.com',
                'password' => 'receptionist123',
                'roles' => ['ROLE_RECEPTIONIST'],
                'firstName' => 'Jane',
                'lastName' => 'Staff'
            ],
        ];

        foreach ($users as $userData) {
            $user = new User();
            $user->setEmail($userData['email']);
            $user->setFirstName($userData['firstName']);
            $user->setLastName($userData['lastName']);
            $user->setRoles($userData['roles']);
            $user->setActive(true);
            $user->setPasswordHash($this->passwordHasher->hashPassword($user, $userData['password']));
            
            $this->entityManager->persist($user);

            // Create Profile for Doctor
            if (in_array('ROLE_DOCTOR', $userData['roles'])) {
                $doctorProfile = new DoctorProfile();
                $doctorProfile->setUser($user);
                $doctorProfile->setSpecialization('General Medicine');
                $doctorProfile->setLicenseNumber('DOC-123456');
                $doctorProfile->setCreatedAt(new \DateTime());
                $doctorProfile->setUpdatedAt(new \DateTime());
                $this->entityManager->persist($doctorProfile);
                $user->setDoctorProfile($doctorProfile);
            }

            // Create Profile for Patient
            if (in_array('ROLE_PATIENT', $userData['roles'])) {
                $patientRecord = new PatientRecord();
                $patientRecord->setUser($user);
                $patientRecord->setAddress('123 Health St, Wellness City');
                $patientRecord->setEmergencyContact('Jane Doe: +216 99 888 777');
                $patientRecord->setDateOfBirth(new \DateTime('1990-01-01'));
                $patientRecord->setCreatedAt(new \DateTime());
                $patientRecord->setUpdatedAt(new \DateTime());
                $this->entityManager->persist($patientRecord);
                $user->setPatientRecord($patientRecord);
            }
        }

        $this->entityManager->flush();

        $io->success('Database seeded successfully!');
        
        $io->table(
            ['Email', 'Password', 'Roles'],
            [
                ['admin@smartcare.com', 'admin123', 'ROLE_ADMIN'],
                ['doctor@smartcare.com', 'doctor123', 'ROLE_DOCTOR'],
                ['patient@smartcare.com', 'patient123', 'ROLE_PATIENT'],
                ['receptionist@smartcare.com', 'receptionist123', 'ROLE_RECEPTIONIST'],
            ]
        );

        return Command::SUCCESS;
    }
}
