<?php

use App\Entity\User;
use App\Kernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Dotenv\Dotenv;

require __DIR__ . '/vendor/autoload.php';

if (file_exists(__DIR__ . '/.env')) {
    (new Dotenv())->bootEnv(__DIR__ . '/.env');
}

$kernel = new Kernel($_SERVER['APP_ENV'] ?? 'dev', (bool) ($_SERVER['APP_DEBUG'] ?? true));
$kernel->boot();

$container = $kernel->getContainer();
$entityManager = $container->get('doctrine')->getManager();
$userRepository = $entityManager->getRepository(User::class);

$users = $userRepository->findAll();

echo "User Accounts:\n";
foreach ($users as $user) {
    $roles = $user->getRoles();
    if (in_array('ROLE_ADMIN', $roles)) {
        echo "[ADMIN] Email: " . $user->getEmail() . " | Name: " . $user->getFullName() . "\n";
    } elseif (in_array('ROLE_DOCTOR', $roles)) {
        echo "[DOCTOR] Email: " . $user->getEmail() . " | Name: " . $user->getFullName() . "\n";
    } else {
        echo "[PATIENT] Email: " . $user->getEmail() . " | Name: " . $user->getFullName() . "\n";
    }
}
