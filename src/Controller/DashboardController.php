<?php

namespace App\Controller;

use App\Repository\AppointmentRepository;
use App\Repository\DoctorProfileRepository;
use App\Repository\PatientRecordRepository;
use App\Repository\ServiceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class DashboardController extends AbstractController
{
    #[Route('/', name: 'app_dashboard')]
    public function index(
        Request $request,
        AppointmentRepository $appointmentRepository,
        DoctorProfileRepository $doctorProfileRepository,
        PatientRecordRepository $patientRecordRepository,
        ServiceRepository $serviceRepository,
        \App\Repository\UsersRepository $usersRepository
    ): Response {
        $user = $this->getUser();
        
        // --- Admin Dashboard Data ---
        if ($this->isGranted('ROLE_ADMIN')) {
            $data = $this->getAdminDashboardData($appointmentRepository, $doctorProfileRepository, $patientRecordRepository, $serviceRepository, $usersRepository);
            return $this->render('dashboard/index_admin.html.twig', $data);

        }

        // --- Receptionist Dashboard Data ---
        if ($this->isGranted('ROLE_RECEPTIONIST')) {
            $data = $this->getAdminDashboardData($appointmentRepository, $doctorProfileRepository, $patientRecordRepository, $serviceRepository, $usersRepository);
            return $this->render('dashboard/index_receptionist.html.twig', $data);
        }

        // --- Doctor Dashboard Data ---
        if ($this->isGranted('ROLE_DOCTOR')) {
            $doctorProfile = $user->getDoctorProfile();
            
            $myPatientsCount = 0;
            $myPendingAppointments = 0;
            $myTodayAppointments = [];
            $myUpcomingAppointments = [];

            if ($doctorProfile) {
                $myPatientsCount = count($doctorProfile->getPatients());
                
                $myPendingAppointments = count(array_filter(
                    $user->getAppointmentsAsDoctor()->toArray(),
                    fn($a) => $a->getStatus() === 'pending'
                ));

                $todayStr = (new \DateTime('today'))->format('Y-m-d');
                $myTodayAppointments = array_filter(
                    $user->getAppointmentsAsDoctor()->toArray(),
                    fn($a) => $a->getAppointmentDate()->format('Y-m-d') === $todayStr
                );

                $today = new \DateTime('today');
                $myUpcomingAppointments = array_filter(
                    $user->getAppointmentsAsDoctor()->toArray(),
                    fn($a) => $a->getAppointmentDate() >= $today && $a->getAppointmentDate()->format('Y-m-d') !== $todayStr && $a->getStatus() !== 'cancelled'
                );
                
                usort($myTodayAppointments, fn($a, $b) => $a->getAppointmentTime() <=> $b->getAppointmentTime());
                usort($myUpcomingAppointments, function($a, $b) {
                    $dateCmp = $a->getAppointmentDate() <=> $b->getAppointmentDate();
                    return $dateCmp === 0 ? ($a->getAppointmentTime() <=> $b->getAppointmentTime()) : $dateCmp;
                });
            }

            return $this->render('dashboard/index_doctor.html.twig', [
                'my_patients_count' => $myPatientsCount,
                'my_pending_appointments' => $myPendingAppointments,
                'today_appointments' => $myTodayAppointments,
                'upcoming_appointments' => array_slice($myUpcomingAppointments, 0, 5),
            ]);
        }

        // --- Patient Dashboard Data ---
        if ($this->isGranted('ROLE_PATIENT')) {
            $patientRecord = $user->getPatientRecord();
            
            $upcomingAppointments = [];
            $myDoctors = [];
            $pastAppointments = [];

            if ($patientRecord) {
                $myDoctors = $patientRecord->getDoctors();
                
                $today = (new \DateTime('today'))->format('Y-m-d');
                $appointments = $user->getAppointmentsAsPatient()->toArray();

                $upcomingAppointments = array_filter(
                    $appointments,
                    fn($a) => $a->getAppointmentDate()->format('Y-m-d') >= $today && $a->getStatus() !== 'cancelled'
                );

                $pastAppointments = array_filter(
                    $appointments,
                    fn($a) => $a->getAppointmentDate()->format('Y-m-d') < $today
                );

                usort($upcomingAppointments, function($a, $b) {
                    $dateCmp = $a->getAppointmentDate() <=> $b->getAppointmentDate();
                    return $dateCmp === 0 ? ($a->getAppointmentTime() <=> $b->getAppointmentTime()) : $dateCmp;
                });

                usort($pastAppointments, function($a, $b) {
                    $dateCmp = $b->getAppointmentDate() <=> $a->getAppointmentDate();
                    return $dateCmp === 0 ? ($b->getAppointmentTime() <=> $a->getAppointmentTime()) : $dateCmp;
                });
            }

            return $this->render('dashboard/index_patient.html.twig', [
                'upcoming_appointments' => $upcomingAppointments,
                'past_appointments' => array_slice($pastAppointments, 0, 5),
                'my_doctors' => $myDoctors,
            ]);
        }

        return $this->render('dashboard/index_default.html.twig');
    }

    #[Route('/admin/api/stats', name: 'app_dashboard_api_stats')]
    public function apiStats(
        AppointmentRepository $appointmentRepository,
        DoctorProfileRepository $doctorProfileRepository,
        PatientRecordRepository $patientRecordRepository,
        ServiceRepository $serviceRepository,
        \App\Repository\UsersRepository $usersRepository
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        
        $data = $this->getAdminDashboardData($appointmentRepository, $doctorProfileRepository, $patientRecordRepository, $serviceRepository, $usersRepository);
        
        return $this->json($data);
    }

    private function getAdminDashboardData(
        AppointmentRepository $appointmentRepository,
        DoctorProfileRepository $doctorProfileRepository,
        PatientRecordRepository $patientRecordRepository,
        ServiceRepository $serviceRepository,
        \App\Repository\UsersRepository $usersRepository
    ): array {
        $totalDoctors = count($doctorProfileRepository->findAll());
        $totalPatients = count($patientRecordRepository->findAll());
        $totalServices = count($serviceRepository->findAll());
        $totalReceptionists = count($usersRepository->findByRole('ROLE_RECEPTIONIST'));
        
        $pendingAppointments = $appointmentRepository->countByStatus('pending');
        $confirmedAppointments = $appointmentRepository->countByStatus('confirmed');
        $cancelledAppointments = $appointmentRepository->countByStatus('cancelled');
        $noShowAppointments = $appointmentRepository->countByStatus('no_show');
        
        $appointmentsThisWeek = $appointmentRepository->countThisWeek();
        $todayAppointmentsCount = count($appointmentRepository->findToday());
        $totalAppointments = count($appointmentRepository->findAll());

        $totalForRates = $totalAppointments ?: 1;
        $noShowRate = round(($noShowAppointments / $totalForRates) * 100, 1);
        $cancellationRate = round(($cancelledAppointments / $totalForRates) * 100, 1);

        $highRiskAppointments = count($appointmentRepository->findBy(['riskLevel' => 'HIGH']));
        $overbookingRecommendation = (int) ceil($highRiskAppointments / 3);

        $dailyStats = $appointmentRepository->countDailyLastDays(7);

        return [
            'total_doctors' => $totalDoctors,
            'total_patients' => $totalPatients,
            'total_services' => $totalServices,
            'total_receptionists' => $totalReceptionists,
            'pending_appointments' => $pendingAppointments,
            'confirmed_appointments' => $confirmedAppointments,
            'cancelled_appointments' => $cancelledAppointments,
            'no_show_appointments' => $noShowAppointments,
            'no_show_rate' => $noShowRate,
            'cancellation_rate' => $cancellationRate,
            'high_risk_appointments' => $highRiskAppointments,
            'overbooking_recommendation' => $overbookingRecommendation,
            'appointments_this_week' => $appointmentsThisWeek,
            'today_appointments_count' => $todayAppointmentsCount,
            'total_appointments' => $totalAppointments,
            'chart_daily_data' => array_column($dailyStats, 'count'),
            'chart_daily_labels' => array_map(fn($d) => $d['date']->format('d/m'), $dailyStats),
        ];
    }

}
