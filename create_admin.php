#!/usr/bin/env php
<?php

declare(strict_types=1);

use App\Entity\User;
use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;

require __DIR__ . '/vendor/autoload.php';

if (is_file(__DIR__ . '/.env')) {
    (new Dotenv())->bootEnv(__DIR__ . '/.env');
}

$email = $argv[1] ?? 'admin@smartcare.tn';
$password = $argv[2] ?? 'Admin@123';
$firstName = $argv[3] ?? 'Admin';
$lastName = $argv[4] ?? 'System';

$kernel = new Kernel($_SERVER['APP_ENV'] ?? 'dev', (bool) ($_SERVER['APP_DEBUG'] ?? true));
$kernel->boot();

$container = $kernel->getContainer();
$entityManager = $container->get('doctrine')->getManager();

$userRepository = $entityManager->getRepository(User::class);
$admin = $userRepository->findOneBy(['email' => $email]);

if (!$admin instanceof User) {
    $admin = new User();
    $admin->setEmail($email);
    $admin->setFirstName($firstName);
    $admin->setLastName($lastName);
    $admin->setRoles(['ROLE_ADMIN']);
    $admin->setActive(true);
    $admin->setPhone('21650000');
    $entityManager->persist($admin);
}

$hashedPassword = password_hash($password, PASSWORD_BCRYPT);
if (!is_string($hashedPassword) || $hashedPassword === '') {
    throw new RuntimeException('Failed to hash admin password.');
}

$admin->setPasswordHash($hashedPassword);
$admin->setRoles(['ROLE_ADMIN']);
$admin->setActive(true);

$entityManager->flush();

echo "Admin ready.\n";
echo "Email: {$email}\n";
echo "Password: {$password}\n";
