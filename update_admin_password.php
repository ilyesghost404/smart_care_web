<?php
use App\Entity\User;
use App\Kernel;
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

$admin = $userRepository->findOneBy(['email' => 'admin@smartcare.test']);

if ($admin) {
    $admin->setPasswordHash('$2y$13$RKSYoDEL7Fb2i5rVt3GLee9IMHI6BTwZUa3uJ5CT15wQ56r86Isei');
    $entityManager->flush();
    echo "Password updated successfully for admin@smartcare.test.\n";
} else {
    echo "Admin user not found.\n";
}
