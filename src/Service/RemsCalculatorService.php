<?php

namespace App\Service;

use App\Entity\Appointment;

class RemsCalculatorService
{
    public function calculate(Appointment $appointment): int
    {
        $score = 0;
        $patient = $appointment->getPatient();
        
        // 1. Age Score
        if ($patient && $patient->getPatientRecord() && $patient->getPatientRecord()->getDateOfBirth()) {
            $dob = $patient->getPatientRecord()->getDateOfBirth();
            $age = $dob->diff(new \DateTime())->y;

            if ($age > 74) $score += 6;
            elseif ($age >= 65) $score += 5;
            elseif ($age >= 55) $score += 3;
            elseif ($age >= 45) $score += 2;
        }

        // 2. Heart Rate (HR)
        $hr = $appointment->getHeartRate();
        if ($hr !== null) {
            if ($hr > 179 || $hr <= 39) $score += 4;
            elseif ($hr >= 140 || ($hr >= 40 && $hr <= 54)) $score += 3;
            elseif (($hr >= 110 && $hr <= 139) || ($hr >= 55 && $hr <= 69)) $score += 2;
        }

        // 3. Mean Arterial Pressure (MAP)
        $map = $appointment->getMap();
        if ($map !== null) {
            if ($map > 159 || $map <= 49) $score += 4;
            elseif ($map >= 130 && $map <= 159) $score += 3;
            elseif (($map >= 110 && $map <= 129) || ($map >= 50 && $map <= 69)) $score += 2;
        }

        // 4. Respiratory Rate (RR)
        $rr = $appointment->getRespiratoryRate();
        if ($rr !== null) {
            if ($rr > 49 || $rr <= 5) $score += 4;
            elseif ($rr >= 35 && $rr <= 49) $score += 3;
            elseif ($rr >= 6 && $rr <= 9) $score += 2;
            elseif (($rr >= 25 && $rr <= 34) || ($rr >= 10 && $rr <= 11)) $score += 1;
        }

        // 5. Oxygen Saturation (SpO2)
        $spo2 = $appointment->getSpo2();
        if ($spo2 !== null) {
            if ($spo2 < 75) $score += 4;
            elseif ($spo2 >= 75 && $spo2 <= 85) $score += 3;
            elseif ($spo2 >= 86 && $spo2 <= 89) $score += 1;
        }

        // 6. Glasgow Coma Scale (GCS)
        $gcs = $appointment->getGcs();
        if ($gcs !== null) {
            if ($gcs < 5) $score += 4;
            elseif ($gcs >= 5 && $gcs <= 7) $score += 3;
            elseif ($gcs >= 8 && $gcs <= 10) $score += 2;
            elseif ($gcs >= 11 && $gcs <= 13) $score += 1;
        }

        return $score;
    }
}
