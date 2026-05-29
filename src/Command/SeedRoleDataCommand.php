<?php

namespace App\Command;

use App\Entity\User;
use App\Entity\Service;
use App\Entity\DoctorProfile;
use App\Entity\PatientRecord;
use App\Entity\Appointment;
use App\Entity\ActivityLog;
use App\Entity\DoctorAnalytics;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:seed-roles-data',
    description: 'Seeds the database with more clinical data for Admin and Receptionist roles',
)]
class SeedRoleDataCommand extends Command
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
        $io->title('Seeding Clinical Data for Admin & Receptionist...');

        // 1. Get existing services
        $services = $this->entityManager->getRepository(Service::class)->findAll();
        if (empty($services)) {
            $io->error('Please run app:seed-data first to create services.');
            return Command::FAILURE;
        }

        // 2. Create more Doctors
        $io->section('Creating more Doctors');
        $docData = [
            ['Sarah', 'Connor', 's.connor@smartcare.com', 'Cardiologie', 'LIC-CAR-9988'],
            ['James', 'Gordon', 'j.gordon@smartcare.com', 'Pédiatrie', 'LIC-PED-7766'],
            ['Ellen', 'Ripley', 'e.ripley@smartcare.com', 'Neurologie', 'LIC-NEU-5544'],
        ];

        $doctors = [];
        foreach ($docData as $d) {
            $user = new User();
            $user->setEmail($d[2]);
            $user->setFirstName($d[0]);
            $user->setLastName($d[1]);
            $user->setRoles(['ROLE_DOCTOR']);
            $user->setActive(true);
            $user->setPasswordHash($this->passwordHasher->hashPassword($user, 'doctor123'));
            $this->entityManager->persist($user);

            $profile = new DoctorProfile();
            $profile->setUser($user);
            $profile->setSpecialization($d[3]);
            $profile->setLicenseNumber($d[4]);
            $this->entityManager->persist($profile);
            
            $doctors[] = $user;
            
            // Create initial analytics
            $analytics = new DoctorAnalytics();
            $analytics->setDoctor($profile);
            $analytics->setTrustScore(rand(70, 95));
            $analytics->setActivityScore(rand(60, 90));
            $analytics->setAttendanceRate(rand(85, 100));
            $analytics->setCompletionRate(rand(80, 100));
            $analytics->setCancellationRate(rand(0, 10));
            $this->entityManager->persist($analytics);
        }

        // 3. Create more Patients
        $io->section('Creating more Patients');
        $patNames = [
            ['Alice', 'Wonderland'], ['Bob', 'Marley'], ['Charlie', 'Brown'], 
            ['David', 'Bowie'], ['Eve', 'Online'], ['Frank', 'Castle'],
            ['Grace', 'Hopper'], ['Hank', 'Pym'], ['Ivy', 'Pepper'], ['Jack', 'Sparrow']
        ];

        $patients = [];
        foreach ($patNames as $p) {
            $user = new User();
            $user->setEmail(strtolower($p[0]) . '.' . strtolower($p[1]) . '@gmail.com');
            $user->setFirstName($p[0]);
            $user->setLastName($p[1]);
            $user->setRoles(['ROLE_PATIENT']);
            $user->setActive(true);
            $user->setPasswordHash($this->passwordHasher->hashPassword($user, 'patient123'));
            $this->entityManager->persist($user);

            $record = new PatientRecord();
            $record->setUser($user);
            $record->setAddress('Street ' . rand(1, 100) . ', City');
            $record->setDateOfBirth(new \DateTime('-' . rand(18, 70) . ' years'));
            $this->entityManager->persist($record);
            
            $patients[] = $user;
        }

        $this->entityManager->flush();

        // 4. Create Appointments
        $io->section('Creating Appointments');
        $statuses = [
            Appointment::STATUS_PENDING, 
            Appointment::STATUS_CONFIRMED, 
            Appointment::STATUS_CANCELLED, 
            Appointment::STATUS_NO_SHOW
        ];

        for ($i = 0; $i < 40; $i++) {
            $appointment = new Appointment();
            $appointment->setDoctor($doctors[array_rand($doctors)]);
            $appointment->setPatient($patients[array_rand($patients)]);
            
            // Random date in last 7 days or next 7 days
            $days = rand(-7, 7);
            $date = new \DateTime("$days days");
            $appointment->setAppointmentDate($date);
            
            // Random time between 08:00 and 17:00
            $time = new \DateTime(rand(8, 16) . ':' . (rand(0, 3) * 15));
            $appointment->setAppointmentTime($time);
            
            $appointment->setStatus($statuses[array_rand($statuses)]);
            $appointment->setDescription('Consultation de suivi #' . ($i + 1));
            
            $this->entityManager->persist($appointment);
        }

        // 5. Create Activity Logs for Trust Module
        $io->section('Creating Activity Logs');
        $locations = ['Tunis', 'Sfax', 'Sousse', 'Bizerte', 'Monastir'];
        foreach ($doctors as $doc) {
            for ($j = 0; $j < 5; $j++) {
                $log = new ActivityLog();
                $log->setUser($doc);
                $log->setAction('login');
                $log->setIpAddress('197.0.' . rand(1, 255) . '.' . rand(1, 255));
                $log->setLocation($locations[array_rand($locations)]);
                $log->setUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64)');
                $log->setCreatedAt(new \DateTime('-' . rand(1, 48) . ' hours'));
                $this->entityManager->persist($log);
            }
        }

        $this->entityManager->flush();

        $io->success('Clinical data seeded successfully!');
        return Command::SUCCESS;
    }
}
