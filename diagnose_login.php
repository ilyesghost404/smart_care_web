<?php

declare(strict_types=1);

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;

require __DIR__ . '/vendor/autoload.php';

if (is_file(__DIR__ . '/.env')) {
    (new Dotenv())->bootEnv(__DIR__ . '/.env');
}

$kernel = new Kernel($_SERVER['APP_ENV'] ?? 'dev', (bool) ($_SERVER['APP_DEBUG'] ?? true));
$kernel->boot();

$container = $kernel->getContainer();
$entityManager = $container->get('doctrine')->getManager();
$connection = $entityManager->getConnection();

echo "=== Login Diagnostics ===\n\n";
echo "Hash verifier: native password_verify()\n\n";

$columns = $connection->fetchFirstColumn("SELECT column_name FROM information_schema.columns WHERE table_name = 'users' ORDER BY ordinal_position");
$hasRoleColumn = in_array('role', $columns, true);
$hasRolesColumn = in_array('roles', $columns, true);

$roleStatus = $hasRoleColumn ? 'present' : 'missing';
$rolesStatus = $hasRolesColumn ? 'present' : 'missing';

echo "Schema check (users table):\n";
echo "- role column: {$roleStatus}\n";
echo "- roles column: {$rolesStatus}\n\n";

$duplicates = $connection->fetchAllAssociative(
    "SELECT LOWER(TRIM(email)) AS email_key, COUNT(*) AS c
     FROM users
     GROUP BY LOWER(TRIM(email))
     HAVING COUNT(*) > 1
     ORDER BY c DESC, email_key ASC"
);

echo "Email uniqueness check:\n";
if ($duplicates === []) {
    echo "- No duplicate emails found.\n\n";
} else {
    echo "- Duplicate emails found (these can break login provider lookup):\n";
    foreach ($duplicates as $row) {
        echo "  * {$row['email_key']} => {$row['c']} rows\n";
    }
    echo "\n";
}

$users = $connection->fetchAllAssociative('SELECT id, email, password_hash, role FROM users ORDER BY id ASC');
$invalidHashes = [];
$emptyHashes = [];
$recognizedHashes = [];
$emptyRoles = [];

foreach ($users as $user) {
    $email = (string) ($user['email'] ?? '');
    $hash = (string) ($user['password_hash'] ?? '');

    if ($hash === '') {
        $emptyHashes[] = $email;
    } else {
        $info = password_get_info($hash);
        if (($info['algoName'] ?? 'unknown') === 'unknown') {
            $invalidHashes[] = $email;
        } else {
            $recognizedHashes[] = $email;
        }
    }

    $roleValue = trim((string) ($user['role'] ?? ''));
    if ($roleValue === '') {
        $emptyRoles[] = $email;
    }
}

echo "Password hash check:\n";
echo '- Users total: ' . count($users) . "\n";
echo '- Empty password hashes: ' . count($emptyHashes) . "\n";
if ($emptyHashes !== []) {
    echo '  * ' . implode(', ', $emptyHashes) . "\n";
}
echo '- Recognized password_hash() formats: ' . count($recognizedHashes) . "\n";
echo '- Invalid/unrecognized hashes: ' . count($invalidHashes) . "\n";
if ($invalidHashes !== []) {
    echo '  * ' . implode(', ', $invalidHashes) . "\n";
    echo "  hint: these accounts likely store legacy/plaintext passwords and need reset.\n";
}
echo "\n";

echo "Role check:\n";
echo '- Users with empty roles: ' . count($emptyRoles) . "\n";
if ($emptyRoles !== []) {
    echo '  * ' . implode(', ', $emptyRoles) . "\n";
}
echo "\n";

$emailArg = $argv[1] ?? null;
$passwordArg = $argv[2] ?? null;
$repairFlag = $argv[3] ?? '';
$repairRequested = in_array(strtolower((string) $repairFlag), ['--repair', '--repair-hash', 'repair'], true);

if (is_string($emailArg) && $emailArg !== '' && is_string($passwordArg) && $passwordArg !== '') {
    echo "Credential check for: {$emailArg}\n";
    $normalizedEmail = strtolower(trim($emailArg));
    $matches = $connection->fetchAllAssociative(
        'SELECT id, email, password_hash, role FROM users WHERE LOWER(TRIM(email)) = :email ORDER BY id ASC',
        ['email' => $normalizedEmail]
    );

    if ($matches === []) {
        echo "- No user found for this email.\n";
    } elseif (count($matches) > 1) {
        echo "- Multiple users found for this email (login will fail).\n";
    } else {
        $candidate = $matches[0];
        $hash = (string) ($candidate['password_hash'] ?? '');
        $valid = $hash !== '' && password_verify($passwordArg, $hash);
        echo '- Password valid: ' . ($valid ? 'yes' : 'no') . "\n";
        echo '- Raw role value: ' . ((string) ($candidate['role'] ?? '')) . "\n";
        echo '- Stored hash prefix: ' . substr($hash, 0, 10) . "\n";

        if ($repairRequested) {
            $newHash = password_hash($passwordArg, PASSWORD_BCRYPT);
            if (!is_string($newHash) || $newHash === '') {
                throw new RuntimeException('Unable to generate a password hash.');
            }

            $updated = $connection->executeStatement(
                'UPDATE users SET password_hash = :hash WHERE LOWER(TRIM(email)) = :email',
                [
                    'hash' => $newHash,
                    'email' => $normalizedEmail,
                ]
            );

            if ($updated !== 1) {
                throw new RuntimeException('Repair failed: no row updated.');
            }

            $updatedHash = (string) $connection->fetchOne(
                'SELECT password_hash FROM users WHERE LOWER(TRIM(email)) = :email LIMIT 1',
                ['email' => $normalizedEmail]
            );

            $validAfterRepair = $updatedHash !== '' && password_verify($passwordArg, $updatedHash);

            echo '- Repair requested: yes\n';
            echo '- Updated hash prefix: ' . substr($updatedHash, 0, 10) . "\n";
            echo '- Password valid after repair: ' . ($validAfterRepair ? 'yes' : 'no') . "\n";
        }
    }

    echo "\n";
} else {
    echo "Tip: pass email+password to test credentials directly.\n";
    echo "Example: php diagnose_login.php admin@smartcare.com admin123\n\n";
    echo "Repair example: php diagnose_login.php admin@smartcare.com admin123 --repair\n\n";
}

echo "Done.\n";
