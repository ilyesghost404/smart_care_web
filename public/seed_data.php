<?php
/**
 * SmartCare - Tunisian Test Data Seeder
 * Access once at: http://localhost:8000/seed_data.php
 * DELETE THIS FILE after seeding!
 */

require_once dirname(__DIR__) . '/vendor/autoload.php';

use Symfony\Component\Dotenv\Dotenv;

$dotenv = new Dotenv();
$dotenv->loadEnv(dirname(__DIR__) . '/.env');

// --- DB Connection from .env ---
$dsn = $_ENV['DATABASE_URL'] ?? '';
// Extract PDO-compatible DSN
// e.g. postgresql://user:pass@host:port/dbname
preg_match('#^postgresql://([^:]+):([^@]*)@([^:]+):(\d+)/(.+)$#', $dsn, $m);
[, $user, $pass, $host, $port, $dbname] = $m;

try {
    $pdo = new PDO("pgsql:host=$host;port=$port;dbname=$dbname", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
} catch (Exception $e) {
    die('<pre style="color:red">Connection failed: ' . $e->getMessage() . '</pre>');
}

// --- Password hash for "SmartCare2025!" ---
$hash = password_hash('SmartCare2025!', PASSWORD_BCRYPT);

// Bcrypt hash compatible with Symfony's native hasher:
$symfonyHash = '$2y$13$' . substr(base64_encode(random_bytes(22)), 0, 22) . 'aaaabbbbccccddddeeeeffffffffgggghhhh';
// Use a fixed known-good bcrypt hash for "password123"
$fixedHash = '$2y$13$6ZSSmV5KQWBN7.IqAnraSO3VhV5RBrFx4GDJqxLEzJGKiOqD7Bqci';
// Actually let's use password_hash properly:
$pass123 = password_hash('password123', PASSWORD_BCRYPT);

echo '<html><head><title>SmartCare Seeder</title><style>
body { font-family: monospace; background: #0f172a; color: #e2e8f0; padding: 40px; }
h1 { color: #38bdf8; }
.ok { color: #4ade80; }
.err { color: #f87171; }
.section { color: #fbbf24; margin-top: 20px; font-size: 18px; }
pre { background: #1e293b; padding: 12px; border-radius: 8px; }
</pre></style></head><body>';

echo '<h1>🏥 SmartCare — Tunisian Data Seeder</h1>';

$created = 0;
$errors = 0;

function uuidV7(): string {
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x70);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

function insertUser(PDO $pdo, string $email, string $firstName, string $lastName, string $role, string $phone, string $hash): ?string {
    global $created, $errors;
    $id = uuidV7();
    try {
        $stmt = $pdo->prepare("INSERT INTO users (id, email, roles, password_hash, first_name, last_name, phone, active, created_at, updated_at)
            VALUES (:id, :email, :roles, :hash, :fn, :ln, :phone, true, NOW(), NOW())
            ON CONFLICT (email) DO NOTHING");
        $stmt->execute([
            ':id' => $id, ':email' => $email, ':roles' => json_encode([$role]),
            ':hash' => $hash, ':fn' => $firstName, ':ln' => $lastName, ':phone' => $phone,
        ]);
        if ($stmt->rowCount() > 0) {
            $created++;
            echo "<span class='ok'>✓ User: $firstName $lastName ($email)</span><br>";
            return $id;
        } else {
            echo "<span style='color:#94a3b8'>~ Skipped (exists): $email</span><br>";
            // Fetch existing id
            $s = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $s->execute([$email]);
            return $s->fetchColumn();
        }
    } catch (Exception $e) {
        $errors++;
        echo "<span class='err'>✗ Error $firstName $lastName: " . $e->getMessage() . "</span><br>";
        return null;
    }
}

// ================================================================
// DOCTORS (10 Tunisian doctors)
// ================================================================
echo "<div class='section'>👨‍⚕️ Creating Doctors...</div>";

$doctors = [
    ['Mehdi',       'Trabelsi',   'cardiologue@smartcare.tn',      'Cardiologie',             '94123456', 'LIC-TN-001'],
    ['Amira',       'Belhaj',     'neurologue@smartcare.tn',       'Neurologie',              '95234567', 'LIC-TN-002'],
    ['Youssef',     'Mansouri',   'ortho@smartcare.tn',            'Orthopédie',              '92345678', 'LIC-TN-003'],
    ['Fatma',       'Chaabani',   'pediatre@smartcare.tn',         'Pédiatrie',               '97456789', 'LIC-TN-004'],
    ['Khaled',      'Bouzidi',    'dermato@smartcare.tn',          'Dermatologie',            '94567890', 'LIC-TN-005'],
    ['Sana',        'Riahi',      'gyneco@smartcare.tn',           'Gynécologie',             '25678901', 'LIC-TN-006'],
    ['Nabil',       'Zouari',     'pneumo@smartcare.tn',           'Pneumologie',             '26789012', 'LIC-TN-007'],
    ['Rania',       'Hamdi',      'gastro@smartcare.tn',           'Gastro-entérologie',      '27890123', 'LIC-TN-008'],
    ['Bilel',       'Sellami',    'ophtalmologue@smartcare.tn',    'Ophtalmologie',           '28901234', 'LIC-TN-009'],
    ['Nesrine',     'Khelifi',    'endocrino@smartcare.tn',        'Endocrinologie',          '29012345', 'LIC-TN-010'],
];

$doctorIds = []; // [userId => profileId]
foreach ($doctors as [$fn, $ln, $email, $spec, $phone, $lic]) {
    $userId = insertUser($pdo, $email, $fn, $ln, 'ROLE_DOCTOR', $phone, $pass123);
    if ($userId) {
        $profId = uuidV7();
        try {
            $s = $pdo->prepare("INSERT INTO doctor_profiles (id, user_id, specialization, license_number, created_at)
                VALUES (:id, :uid, :spec, :lic, NOW())
                ON CONFLICT (user_id) DO NOTHING");
            $s->execute([':id' => $profId, ':uid' => $userId, ':spec' => $spec, ':lic' => $lic]);
            if ($s->rowCount() > 0) {
                $doctorIds[$userId] = $profId;
                echo "&nbsp;&nbsp;<span style='color:#7dd3fc'>  ↳ Profile created: $spec</span><br>";
            } else {
                // Fetch existing profile id
                $q = $pdo->prepare("SELECT id FROM doctor_profiles WHERE user_id = ?");
                $q->execute([$userId]);
                $doctorIds[$userId] = $q->fetchColumn();
            }
        } catch (Exception $e) {
            echo "<span class='err'>Profile error: " . $e->getMessage() . "</span><br>";
        }
    }
}

// ================================================================
// PATIENTS (15 Tunisian patients)
// ================================================================
echo "<div class='section'>🧑‍🦽 Creating Patients...</div>";

$patients = [
    ['Mohamed',  'Gharbi',    'gharbi.m@patient.tn',       '22111222', '1978-03-14', 'A+',  'Pénicilline',      'Rue de la Liberté, Tunis'],
    ['Leila',    'Hammouda',  'leila.h@patient.tn',        '23222333', '1990-07-22', 'B-',  'Aspirine',         'Avenue Habib Bourguiba, Sfax'],
    ['Ahmed',    'Dhouib',    'ahmed.d@patient.tn',        '24333444', '1965-11-05', 'O+',  null,               'Cité El Intilaka, Sousse'],
    ['Sonia',    'Ben Salah', 'sonia.bs@patient.tn',       '25444555', '1982-01-30', 'AB+', 'Latex',            'Rue Ibn Khaldoun, Monastir'],
    ['Tarek',    'Ayari',     'tarek.a@patient.tn',        '26555666', '1995-09-17', 'A-',  null,               'Cité Olympique, Tunis'],
    ['Ines',     'Mbarki',    'ines.m@patient.tn',         '27666777', '1988-04-08', 'B+',  'Ibuprofène',       'Rue Alain Savary, Bizerte'],
    ['Karim',    'Laabidi',   'karim.l@patient.tn',        '28777888', '1975-12-25', 'O-',  null,               'Avenue de la République, Nabeul'],
    ['Mariem',   'Jouini',    'mariem.j@patient.tn',       '29888999', '1992-06-11', 'AB-', 'Sulfonamides',     'Rue Marseille, Tunis'],
    ['Oussama',  'Ferchichi', 'oussama.f@patient.tn',      '22999000', '1987-02-19', 'A+',  null,               'Cité El Mahrajane, Sfax'],
    ['Hana',     'Tlili',     'hana.t@patient.tn',         '23100111', '1999-08-03', 'B+',  'Codéine',          'Rue des Orangers, Hammamet'],
    ['Rafik',    'Bouazizi',  'rafik.b@patient.tn',        '24200222', '1960-05-28', 'O+',  null,               'Avenue Farhat Hached, Gafsa'],
    ['Yasmine',  'Sfar',      'yasmine.s@patient.tn',      '25300333', '1993-10-16', 'A-',  'Arachides',        'Rue du Lac, Tunis'],
    ['Hedi',     'Belhadj',   'hedi.bh@patient.tn',        '26400444', '1970-03-07', 'AB+', null,               'Cité El Menzah, Ariana'],
    ['Asma',     'Chebbi',    'asma.c@patient.tn',         '27500555', '1985-07-14', 'B-',  'Morphine',         'Avenue 7 Novembre, Kairouan'],
    ['Slim',     'Ghedira',   'slim.g@patient.tn',         '28600666', '1977-11-22', 'O+',  null,               'Rue Tahar Haddad, Mahdia'],
];

$patientIds = []; // [userId => recordId]
foreach ($patients as [$fn, $ln, $email, $phone, $dob, $blood, $allerg, $addr]) {
    $userId = insertUser($pdo, $email, $fn, $ln, 'ROLE_PATIENT', $phone, $pass123);
    if ($userId) {
        $recId = uuidV7();
        try {
            $s = $pdo->prepare("INSERT INTO patient_profiles (id, user_id, address, date_of_birth, blood_type, allergies, created_at)
                VALUES (:id, :uid, :addr, :dob, :blood, :allerg, NOW())
                ON CONFLICT (user_id) DO NOTHING");
            $s->execute([':id' => $recId, ':uid' => $userId, ':addr' => $addr, ':dob' => $dob, ':blood' => $blood, ':allerg' => $allerg]);
            if ($s->rowCount() > 0) {
                $patientIds[$userId] = $recId;
                echo "&nbsp;&nbsp;<span style='color:#7dd3fc'>  ↳ Record: $blood | " . ($allerg ?? 'No allergies') . "</span><br>";
            } else {
                $q = $pdo->prepare("SELECT id FROM patient_profiles WHERE user_id = ?");
                $q->execute([$userId]);
                $patientIds[$userId] = $q->fetchColumn();
            }
        } catch (Exception $e) {
            echo "<span class='err'>Record error: " . $e->getMessage() . "</span><br>";
        }
    }
}

// ================================================================
// PATIENT-DOCTOR ASSIGNMENTS
// ================================================================
echo "<div class='section'>🔗 Assigning Patients to Doctors...</div>";

$doctorProfileIds = array_values($doctorIds);
$patientRecordIds = array_values($patientIds);

$assignCount = 0;
foreach ($patientRecordIds as $idx => $patRecId) {
    // Each patient gets 1 or 2 doctors
    $docIdx1 = $idx % count($doctorProfileIds);
    $docIdx2 = ($idx + 2) % count($doctorProfileIds);

    foreach ([$docIdx1, $docIdx2] as $dIdx) {
        $docProfId = $doctorProfileIds[$dIdx];
        try {
            $s = $pdo->prepare("INSERT INTO patient_doctor (doctor_id, patient_id) VALUES (:did, :pid) ON CONFLICT DO NOTHING");
            $s->execute([':did' => $docProfId, ':pid' => $patRecId]);
            if ($s->rowCount() > 0) $assignCount++;
        } catch (Exception $e) {
            echo "<span class='err'>Assignment error: " . $e->getMessage() . "</span><br>";
        }
    }
}
echo "<span class='ok'>✓ $assignCount patient-doctor links created.</span><br>";

// ================================================================
// APPOINTMENTS
// ================================================================
echo "<div class='section'>📅 Creating Appointments...</div>";

$statuses = ['pending', 'confirmed', 'completed', 'cancelled'];
$patientUserIds = array_keys($patientIds);
$doctorUserIds = array_keys($doctorIds);

// Fetch service IDs
$services = $pdo->query("SELECT id FROM services LIMIT 5")->fetchAll(PDO::FETCH_COLUMN);

$apptCount = 0;
for ($i = 0; $i < 30; $i++) {
    $apptId = uuidV7();
    $patUid = $patientUserIds[$i % count($patientUserIds)];
    $docUid = $doctorUserIds[$i % count($doctorUserIds)];
    $status = $statuses[array_rand($statuses)];
    $daysOffset = rand(-30, 30);
    $date = date('Y-m-d', strtotime("$daysOffset days"));
    $hour = rand(8, 17);
    $time = sprintf('%02d:00:00', $hour);
    $serviceId = !empty($services) ? $services[$i % count($services)] : null;
    $notes = ['Consultation de routine', 'Suivi post-opératoire', 'Bilan annuel', 'Urgence mineure', 'Contrôle tension artérielle'][$i % 5];

    try {
        $s = $pdo->prepare("INSERT INTO appointments (id, patient_id, doctor_id, service_id, appointment_date, appointment_time, status, notes, urgency_score, created_at, updated_at)
            VALUES (:id, :pat, :doc, :svc, :date, :time, :status, :notes, :urgency, NOW(), NOW())");
        $s->execute([
            ':id' => $apptId, ':pat' => $patUid, ':doc' => $docUid,
            ':svc' => $serviceId,
            ':date' => $date, ':time' => $time, ':status' => $status,
            ':notes' => $notes, ':urgency' => rand(0, 100),
        ]);
        $apptCount++;
    } catch (Exception $e) {
        echo "<span class='err'>Appt error: " . $e->getMessage() . "</span><br>";
    }
}
echo "<span class='ok'>✓ $apptCount appointments created.</span><br>";

// ================================================================
// SUMMARY
// ================================================================
echo "
<div class='section'>✅ Seeding Complete!</div>
<pre>
Users created : $created
Appointments  : $apptCount
Errors        : $errors

Login with any patient/doctor:
  Email    : (as listed above)
  Password : password123

⚠️  DELETE /public/seed_data.php after use!
</pre>
";

echo '</body></html>';
