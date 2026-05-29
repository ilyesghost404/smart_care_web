<?php
require 'vendor/autoload.php';
$kernel = new App\Kernel('dev', true);
$kernel->boot();
$repo = $kernel->getContainer()->get('doctrine')->getRepository(App\Entity\User::class);
echo "Count: " . count($repo->findByRole('ROLE_RECEPTIONIST'));
