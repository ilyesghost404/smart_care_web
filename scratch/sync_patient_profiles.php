<?php

use App\Entity\PatientRecord;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

require __DIR__.'/../vendor/autoload.php';

(new Symfony\Component\Dotenv\Dotenv())->bootEnv(__DIR__.'/../.env');

$kernel = new App\Kernel('dev', true);
$kernel->boot();

$container = $kernel->getContainer();
$entityManager = $container->get('doctrine')->getManager();

print "Searching for patients missing clinical profiles...\n";

$users = $entityManager->getRepository(User::class)->findAll();
$count = 0;

foreach ($users as $user) {
    if ($user->hasRole('ROLE_PATIENT') && $user->getPatientRecord() === null) {
        print "Creating clinical profile for: " . $user->getFullName() . " (" . $user->getEmail() . ")\n";
        
        $profile = new PatientRecord();
        $profile->setUser($user);
        $profile->setCreatedAt(new \DateTime());
        $profile->setUpdatedAt(new \DateTime());
        // Default values for missing data
        $profile->setAddress('Pending Sync');
        $profile->setEmergencyContact('N/A');
        
        $entityManager->persist($profile);
        $count++;
    }
}

if ($count > 0) {
    $entityManager->flush();
    print "Successfully created $count clinical profiles.\n";
} else {
    print "All patients already have clinical profiles.\n";
}

$kernel->shutdown();
