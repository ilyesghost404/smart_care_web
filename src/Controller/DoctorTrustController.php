<?php

namespace App\Controller;

use App\Entity\ActivityLog;
use App\Entity\Appointment;
use App\Entity\DoctorAnalytics;
use App\Entity\DoctorProfile;
use App\Entity\Service;
use App\Service\DoctorTrustAnalyzerService;
use App\Service\ActivityMonitoringService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/trust')]
#[IsGranted('ROLE_ADMIN')]
class DoctorTrustController extends AbstractController
{
    #[Route('/', name: 'admin_doctor_trust_index')]
    public function index(
        EntityManagerInterface $em,
        DoctorTrustAnalyzerService $analyzer
    ): Response {
        $doctorProfiles = $em->getRepository(DoctorProfile::class)->findAll();
        $analyticsList = [];
        $totalScore = 0;
        $alertCount = 0;
        $inactiveCount = 0;

        foreach ($doctorProfiles as $doctor) {
            // Automatically re-run analysis so that system reacts live to recent logs, overlaps, cancellations.
            $analytic = $analyzer->analyze($doctor);
            $analyticsList[] = $analytic;

            $totalScore += $analytic->getTrustScore();
            $alertCount += count($analytic->getSuspiciousActivity());
            if ($analytic->getActivityScore() < 60) {
                $inactiveCount++;
            }
        }

        $avgTrustScore = count($analyticsList) > 0 ? (int) ($totalScore / count($analyticsList)) : 100;

        return $this->render('admin_trust/index.html.twig', [
            'analytics_list' => $analyticsList,
            'avg_trust_score' => $avgTrustScore,
            'alert_count' => $alertCount,
            'inactive_count' => $inactiveCount,
            'doctor_count' => count($doctorProfiles)
        ]);
    }

    #[Route('/doctor/{id}', name: 'admin_doctor_trust_detail')]
    public function detail(
        string $id,
        EntityManagerInterface $em,
        DoctorTrustAnalyzerService $analyzer
    ): Response {
        $doctor = $em->getRepository(DoctorProfile::class)->find($id);
        if (!$doctor) {
            throw $this->createNotFoundException('Praticien introuvable.');
        }

        // Force immediate re-scan on accessing details to reflect most recent events
        $analytic = $analyzer->analyze($doctor);

        $logs = [];
        if ($doctor->getUser()) {
            $logs = $em->getRepository(ActivityLog::class)->findBy(
                ['user' => $doctor->getUser()],
                ['createdAt' => 'DESC'],
                15
            );
        }

        return $this->render('admin_trust/doctor_detail.html.twig', [
            'doctor' => $doctor,
            'analytic' => $analytic,
            'logs' => $logs
        ]);
    }

    #[Route('/simulate', name: 'admin_doctor_trust_simulate', methods: ['POST'])]
    public function simulate(
        Request $request,
        EntityManagerInterface $em,
        DoctorTrustAnalyzerService $analyzer,
        ActivityMonitoringService $monitor
    ): JsonResponse {
        $data = json_decode($request->getContent(), true);
        $doctorId = $data['doctorId'] ?? '';
        $type = $data['type'] ?? '';

        $doctor = $em->getRepository(DoctorProfile::class)->find($doctorId);
        if (!$doctor) {
            return new JsonResponse(['error' => 'Médecin non trouvé.'], 404);
        }

        $user = $doctor->getUser();
        if (!$user) {
            return new JsonResponse(['error' => 'Utilisateur associé non trouvé.'], 400);
        }

        if ($type === 'sharing') {
            // Simulate account sharing: Log logins from Tunis & Sfax within 1 minute
            $time1 = new \DateTime('-5 minutes');
            $time2 = new \DateTime();

            $log1 = new ActivityLog();
            $log1->setUser($user);
            $log1->setAction('login');
            $log1->setIpAddress('197.0.21.12');
            $log1->setLocation('Tunis');
            $log1->setUserAgent('Firefox / Windows');
            $log1->setCreatedAt($time1);
            $em->persist($log1);

            $log2 = new ActivityLog();
            $log2->setUser($user);
            $log2->setAction('login');
            $log2->setIpAddress('41.226.54.91');
            $log2->setLocation('Sfax');
            $log2->setUserAgent('Safari / iPhone');
            $log2->setCreatedAt($time2);
            $em->persist($log2);

            $em->flush();

        } elseif ($type === 'license') {
            // Find another doctor profile and match their license number
            $all = $em->getRepository(DoctorProfile::class)->findAll();
            foreach ($all as $other) {
                if ($other->getId() !== $doctor->getId()) {
                    $doctor->setLicenseNumber($other->getLicenseNumber());
                    break;
                }
            }
            $em->flush();

        } elseif ($type === 'overlap') {
            // Create two overlapping appointments for this doctor today
            $today = new \DateTime();
            $time = new \DateTime('14:00');

            // Find a patient
            $patients = $em->getRepository(\App\Entity\PatientRecord::class)->findAll();
            $pUser1 = count($patients) > 0 ? $patients[0]->getUser() : $user;
            $pUser2 = count($patients) > 1 ? $patients[1]->getUser() : $user;

            $app1 = new Appointment();
            $app1->setDoctor($user);
            $app1->setPatient($pUser1);
            $app1->setAppointmentDate($today);
            $app1->setAppointmentTime($time);
            $app1->setStatus(Appointment::STATUS_CONFIRMED);
            $app1->setDescription('Consultation A');
            $em->persist($app1);

            $app2 = new Appointment();
            $app2->setDoctor($user);
            $app2->setPatient($pUser2);
            $app2->setAppointmentDate($today);
            $app2->setAppointmentTime($time);
            $app2->setStatus(Appointment::STATUS_CONFIRMED);
            $app2->setDescription('Consultation B (Conflit d\'horaires)');
            $em->persist($app2);

            $em->flush();

        } elseif ($type === 'reset') {
            // Reset license
            $doctor->setLicenseNumber('LIC-' . strtoupper(substr(md5($doctor->getId()), 0, 8)));

            // Delete overlapping simulated appointments
            $apps = $user->getAppointmentsAsDoctor()->toArray();
            foreach ($apps as $app) {
                if ($app->getDescription() === 'Consultation A' || str_contains($app->getDescription(), 'Consultation B')) {
                    $em->remove($app);
                }
            }

            // Delete logs causing sharing anomaly
            $logs = $em->getRepository(ActivityLog::class)->findBy(['user' => $user]);
            foreach ($logs as $l) {
                if ($l->getIpAddress() === '197.0.21.12' || $l->getIpAddress() === '41.226.54.91') {
                    $em->remove($l);
                }
            }

            $em->flush();
        }

        // Re-analyze
        $newAnalytic = $analyzer->analyze($doctor);

        return new JsonResponse([
            'success' => true,
            'trustScore' => $newAnalytic->getTrustScore(),
            'riskLevel' => $newAnalytic->getRiskLevel(),
            'riskColor' => $newAnalytic->getRiskColor(),
            'warnings' => $newAnalytic->getSuspiciousActivity()
        ]);
    }
}
