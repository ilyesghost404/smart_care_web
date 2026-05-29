<?php
try {
    $pdo = new PDO("pgsql:host=127.0.0.1;dbname=smartcare", "postgres", "94124764a");
    $count = $pdo->query("SELECT COUNT(*) FROM appointments")->fetchColumn();
    echo "Total appointments in DB: $count\n";
    $stmt = $pdo->query("SELECT id, patient_name, appointment_date, doctor_id FROM appointments ORDER BY created_at DESC LIMIT 5");
    print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
