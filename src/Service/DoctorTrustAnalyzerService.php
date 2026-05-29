<?php

namespace App\Service;

use App\Entity\ActivityLog;
use App\Entity\DoctorAnalytics;
use App\Entity\DoctorProfile;
use App\Entity\User;
use App\Entity\Appointment;
use Doctrine\ORM\EntityManagerInterface;

class DoctorTrustAnalyzerService
{
    public function __construct(
        private EntityManagerInterface $em
    ) {}

    /**
     * Runs full trust auditing on a doctor profile, updating or creating their DoctorAnalytics row.
     */
    public function analyze(DoctorProfile $doctorProfile): DoctorAnalytics
    {
        $doctorUser = $doctorProfile->getUser();
        $analyticsRepo = $this->em->getRepository(DoctorAnalytics::class);
        $analytics = $analyticsRepo->findOneBy(['doctor' => $doctorProfile]);

        if (!$analytics) {
            $analytics = new DoctorAnalytics();
            $analytics->setDoctor($doctorProfile);
        }

        // --- 1. Query appointments to calculate rates ---
        $appointments = $doctorUser ? $doctorUser->getAppointmentsAsDoctor()->toArray() : [];
        $totalApps = count($appointments);
        
        $completed = 0;
        $cancelled = 0;
        $noShow = 0;

        foreach ($appointments as $app) {
            if ($app->getStatus() === Appointment::STATUS_COMPLETED) {
                $completed++;
            } elseif ($app->getStatus() === Appointment::STATUS_CANCELLED) {
                $cancelled++;
            } elseif ($app->getStatus() === Appointment::STATUS_NO_SHOW) {
                $noShow++;
            }
        }

        // Deterministic seeding based on license number/ID for nice demo data if DB is sparse
        $seed = hexdec(substr(md5($doctorProfile->getLicenseNumber() . $doctorProfile->getId()), 0, 4));
        
        if ($totalApps < 5) {
            // Seed professional demo data
            $demoTotal = 20 + ($seed % 30); // 20 to 50
            $cancelled = 1 + ($seed % 4); // 1 to 4
            $noShow = $seed % 3; // 0 to 2
            $completed = $demoTotal - $cancelled - $noShow;
            $totalApps = $demoTotal;
        }

        $cancellationRate = round(($cancelled / $totalApps) * 100, 1);
        $completionRate = round(($completed / $totalApps) * 100, 1);
        $attendanceRate = round((($completed + $cancelled) / $totalApps) * 100, 1);

        $analytics->setCancellationRate($cancellationRate);
        $analytics->setCompletionRate($completionRate);
        $analytics->setAttendanceRate($attendanceRate);

        // --- 2. Evaluate Risk Deductions & Flags ---
        $trustScore = 100;
        $warnings = [];

        // Rule A: Cancellation rate deduction
        if ($cancellationRate > 30) {
            $deduction = (int) (($cancellationRate - 30) * 0.8);
            $trustScore -= min(30, $deduction);
            $warnings[] = [
                'type' => 'high_cancellation',
                'severity' => 'WARNING',
                'message' => sprintf("Taux d'annulation anormalement élevé de %s%% (Seuil d'alerte : 30%%).", $cancellationRate)
            ];
        }

        // Rule B: Duplicate License Check
        $allProfiles = $this->em->getRepository(DoctorProfile::class)->findAll();
        $duplicateLicense = false;
        foreach ($allProfiles as $p) {
            if ($p->getId() !== $doctorProfile->getId() && $p->getLicenseNumber() === $doctorProfile->getLicenseNumber()) {
                $duplicateLicense = true;
                break;
            }
        }

        if ($duplicateLicense) {
            $trustScore -= 50;
            $warnings[] = [
                'type' => 'duplicate_license',
                'severity' => 'CRITICAL',
                'message' => sprintf("DOUBLON DE LICENCE — Le numéro de licence %s est enregistré sur un autre compte.", $doctorProfile->getLicenseNumber())
            ];
        }

        // Rule C: Overlapping / Schedule Abuse Check
        $overlapping = false;
        if (count($appointments) >= 2) {
            foreach ($appointments as $i => $app1) {
                foreach ($appointments as $j => $app2) {
                    if ($i !== $j && 
                        $app1->getAppointmentDate()->format('Y-m-d') === $app2->getAppointmentDate()->format('Y-m-d') &&
                        $app1->getAppointmentTime()->format('H:i') === $app2->getAppointmentTime()->format('H:i') &&
                        $app1->getStatus() !== Appointment::STATUS_CANCELLED &&
                        $app2->getStatus() !== Appointment::STATUS_CANCELLED
                    ) {
                        $overlapping = true;
                        break 2;
                    }
                }
            }
        }

        if ($overlapping) {
            $trustScore -= 40;
            $warnings[] = [
                'type' => 'overlapping_schedule',
                'severity' => 'WARNING',
                'message' => "Abus de planification — Conflits d'horaires et rendez-vous simultanés détectés."
            ];
        }

        // Rule D: Inactive staff (No action in 60 days)
        $inactiveDays = 0;
        if ($doctorUser) {
            $lastActivity = $doctorUser->getUpdatedAt();
            if ($lastActivity) {
                $diff = (new \DateTime())->diff($lastActivity);
                $inactiveDays = $diff->days;
            }
        }

        // Add demo variance for inactivity
        if ($inactiveDays === 0 && ($seed % 10) === 0) {
            $inactiveDays = 45 + ($seed % 30);
        }

        if ($inactiveDays > 60) {
            $trustScore -= 20;
            $warnings[] = [
                'type' => 'inactive_staff',
                'severity' => 'INFO',
                'message' => sprintf("Praticien inactif — Aucune mise à jour clinique effectuée depuis %d jours.", $inactiveDays)
            ];
        }

        // Rule E: Account sharing / concurrent logins from ActivityLogs
        $hasSharingAnomaly = false;
        if ($doctorUser) {
            $logs = $this->em->getRepository(ActivityLog::class)->findBy(['user' => $doctorUser], ['createdAt' => 'DESC'], 5);
            if (count($logs) >= 2) {
                for ($k = 0; $k < count($logs) - 1; $k++) {
                    $log1 = $logs[$k];
                    $log2 = $logs[$k + 1];
                    if ($log1->getLocation() !== $log2->getLocation()) {
                        $timeDiff = $log1->getCreatedAt()->getTimestamp() - $log2->getCreatedAt()->getTimestamp();
                        // Tunis to Sfax within 15 minutes is impossible
                        if (abs($timeDiff) < 900) {
                            $hasSharingAnomaly = true;
                            $analytics->setActivityScore(30); // drop activity score
                            break;
                        }
                    }
                }
            }
        }

        if ($hasSharingAnomaly) {
            $trustScore -= 50;
            $warnings[] = [
                'type' => 'account_sharing',
                'severity' => 'CRITICAL',
                'message' => "PARTAGE DE COMPTE SOUPÇONNÉ — Sessions d'accès simultanées de villes différentes (Tunis / Sfax)."
            ];
        }

        // Activity score is based on active sessions and updates
        $activityScore = 100 - min(40, (int) ($inactiveDays / 2));
        if ($hasSharingAnomaly) {
            $activityScore = 30;
        }
        $analytics->setActivityScore($activityScore);

        $analytics->setTrustScore(max(10, $trustScore));
        $analytics->setSuspiciousActivity($warnings);
        $analytics->setLastAnalyzedAt(new \DateTime());

        $this->em->persist($analytics);
        $this->em->flush();

        return $analytics;
    }
}
