<?php

namespace App\Service;

use App\Entity\Appointment;
use App\Repository\AppointmentRepository;

class AppointmentPredictorService
{
    public function __construct(
        private AppointmentRepository $appointmentRepository,
        private WeatherService $weatherService
    ) {}

    /**
     * Predict risk score (0-100) and risk level (LOW, MEDIUM, HIGH) for an appointment.
     *
     * @return array{score: float, level: string}
     */
    public function predict(Appointment $appointment): array
    {
        $score = 0;
        $patient = $appointment->getPatient();

        if ($patient) {
            // 1. Patient History: Cancellations & No-Shows
            $cancellations = $this->appointmentRepository->countPreviousCancellations($patient);
            $noShows = $this->appointmentRepository->countPreviousNoShows($patient);
            $completed = $this->appointmentRepository->countPreviousCompleted($patient);

            $score += min($cancellations * 25, 50);
            $score += min($noShows * 35, 70);

            // New Patient penalty (if no history of completed appointments)
            if ($completed === 0 && $cancellations === 0 && $noShows === 0) {
                $score += 10;
            }
        } else {
            // No patient assigned yet (staff booking draft)
            $score += 15;
        }

        // 2. Lead Time Risk (Days between booking creation and appointment date)
        $createdAt = $appointment->getCreatedAt() ?? new \DateTime();
        $apptDate = $appointment->getAppointmentDate();

        if ($apptDate) {
            $diff = $createdAt->diff($apptDate);
            $days = (int) $diff->format('%r%a');
            if ($days > 30) {
                $score += 15;
            } elseif ($days > 14) {
                $score += 8;
            }
        }

        // 3. Timing Risk (Mondays < 10AM, Fridays >= 4PM, or Weekends)
        $apptTime = $appointment->getAppointmentTime();
        if ($apptDate && $apptTime) {
            $dayOfWeek = (int) $apptDate->format('N'); // 1 = Monday, 7 = Sunday
            $hour = (int) $apptTime->format('H');

            if ($dayOfWeek === 1 && $hour < 10) {
                $score += 15; // Monday morning
            } elseif ($dayOfWeek === 5 && $hour >= 16) {
                $score += 15; // Friday evening
            } elseif ($dayOfWeek >= 6) {
                $score += 15; // Weekend
            }
        }

        // 4. Weather Risk (Rainy/Stormy adds +15 points)
        if ($apptDate) {
            $weather = $this->weatherService->getWeatherForDate($apptDate);
            if ($weather === 'rainy' || $weather === 'stormy') {
                $score += 15;
            }
        }

        // Cap score between 5 and 100
        $finalScore = (float) max(5, min($score, 100));

        // Risk Level mapping
        $level = 'LOW';
        if ($finalScore >= 70) {
            $level = 'HIGH';
        } elseif ($finalScore >= 40) {
            $level = 'MEDIUM';
        }

        return [
            'score' => $finalScore,
            'level' => $level,
        ];
    }
}
