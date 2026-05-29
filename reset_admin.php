<?php

use App\Entity\User;
use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

require __DIR__ . '/vendor/autoload.php';

if (file_exists(__DIR__ . '/.env')) {
    (new Dotenv())->bootEnv(__DIR__ . '/.env');
}

$kernel = new Kernel($_SERVER['APP_ENV'] ?? 'dev', (bool) ($_SERVER['APP_DEBUG'] ?? true));
$kernel->boot();

$container = $kernel->getContainer();
$entityManager = $container->get('doctrine')->getManager();
$userRepository = $entityManager->getRepository(User::class);
$passwordHasher = $container->get('security.user_password_hasher');

$admin = $userRepository->findOneBy(['email' => 'admin@smartcare.test']);

if ($admin) {
    $newPassword = 'admin123';
    $hashedPassword = $passwordHasher->hashPassword($admin, $newPassword);
    $admin->setPasswordHash($hashedPassword);
    $entityManager->flush();
    echo "Password for admin@smartcare.test has been reset to: $newPassword\n";
} else {
    echo "Admin user not found.\n";
}
