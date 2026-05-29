<?php

use App\Entity\User;
use App\Kernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Dotenv\Dotenv;

require __DIR__ . '/vendor/autoload.php';

(new Dotenv())->bootEnv(__DIR__ . '/.env');

$kernel = new Kernel($_SERVER['APP_ENV'], (bool) $_SERVER['APP_DEBUG']);
$kernel->boot();

$container = $kernel->getContainer();
$entityManager = $container->get('doctrine')->getManager();
$userRepository = $entityManager->getRepository(User::class);

$admins = $userRepository->findAll();

echo "Admin Users:\n";
foreach ($admins as $user) {
    if (in_array('ROLE_ADMIN', $user->getRoles())) {
        echo "Email: " . $user->getEmail() . " | Full Name: " . $user->getFullName() . "\n";
    }
}
