<?php

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

if (file_exists(dirname(__DIR__).'/.env')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

$kernel = new App\Kernel($_SERVER['APP_ENV'] ?? 'dev', $_SERVER['APP_DEBUG'] ?? true);
$kernel->boot();

$container = $kernel->getContainer();
/** @var EntityManagerInterface $em */
$em = $container->get('doctrine.orm.entity_manager');

$admin = new User();
$admin->setEmail('admin@smartcare.test');
$admin->setFirstName('System');
$admin->setLastName('Admin');
$admin->setRoles(['ROLE_ADMIN']);
// BCrypt hash for 'admin123'
$admin->setPasswordHash(password_hash('admin123', PASSWORD_BCRYPT));
$admin->setActive(true);

$em->persist($admin);
$em->flush();

echo "Admin user created: admin@smartcare.test / admin123\n";
