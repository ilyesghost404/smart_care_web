<?php
try {
    $pdo = new PDO("pgsql:host=127.0.0.1;dbname=smartcare", "postgres", "94124764a");
    $stmt = $pdo->query("SELECT id, patient_name, patient_phone, appointment_date, appointment_time, status, doctor_id, patient_id FROM appointments ORDER BY created_at DESC LIMIT 10");
    print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
    
    echo "\nUsers:\n";
    $stmt = $pdo->query("SELECT id, first_name, last_name, roles FROM users WHERE id IN (SELECT DISTINCT doctor_id FROM appointments) OR id IN (SELECT DISTINCT patient_id FROM appointments)");
    print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
