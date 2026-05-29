<?php
// Diagnostic Bridge script to test NotificationService directly 

use Symfony\Component\Dotenv\Dotenv;
use App\Service\NotificationService;
use Monolog\Logger;
use Monolog\Handler\StreamHandler;

require dirname(__DIR__).'/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

// Create manual logger
$logger = new Logger('test');
$logger->pushHandler(new StreamHandler('php://stdout'));

echo "DIAGNOSTIC START:\n";
echo "Extracting .env variables directly:\n";

$sid = $_ENV['TWILIO_SID'] ?? null;
$token = $_ENV['TWILIO_TOKEN'] ?? null;
$fromSms = $_ENV['TWILIO_FROM_SMS'] ?? null;

echo "SID present: " . ($sid ? "YES" : "NO") . "\n";
echo "Token present: " . ($token ? "YES" : "NO") . "\n";
echo "FromSms present: " . ($fromSms ? "YES" : "NO") . "\n";

echo "\nInitializing service manually...\n";

$notifier = new NotificationService($logger, $sid, $token, $fromSms, null);

$targetNumber = '50227321';
$msg = '🔔 SmartCare Diagnostic: Live connection confirmed!';

echo "Dispatching to: $targetNumber...\n";

$result = $notifier->sendSms($targetNumber, $msg);

echo "\n-----------------------------------------\n";
echo "FINAL STATUS: " . ($result ? "✅ SUCCESS DISPATCH!" : "❌ FAILED DISPATCH!") . "\n";
echo "-----------------------------------------\n";
echo "DIAGNOSTIC END.\n";
