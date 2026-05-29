<?php

namespace App\Controller;

use App\Entity\Appointment;
use App\Entity\Notification;
use App\Entity\User;
use App\Form\AppointmentType;
use App\Repository\AppointmentRepository;
use App\Repository\UsersRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/appointments')]
class AppointmentsController extends AbstractController
{
    #[Route('/', name: 'appointments_index', methods: ['GET'])]
    public function index(Request $request, AppointmentRepository $appointmentRepository, EntityManagerInterface $em): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        // Automatically mark confirmed appointments with expired dates as Completed & billable
        $today = new \DateTime('today');
        $expiredConfirmedAppointments = $appointmentRepository->createQueryBuilder('a')
            ->where('a.status = :status')
            ->andWhere('a.appointmentDate < :today')
            ->setParameter('status', Appointment::STATUS_CONFIRMED)
            ->setParameter('today', $today)
            ->getQuery()
            ->getResult();

        if (!empty($expiredConfirmedAppointments)) {
            foreach ($expiredConfirmedAppointments as $expiredApp) {
                $expiredApp->setStatus(Appointment::STATUS_COMPLETED);
                
                // Create a notification for the patient so they know they have a bill to pay!
                $pNotif = new Notification();
                $pNotif->setUser($expiredApp->getPatient());
                $pNotif->setTitle('🧾 Facture de Consultation Disponible');
                $pNotif->setContent(sprintf('Votre consultation du %s avec le Dr %s est terminée. Votre facture est disponible pour règlement.', $expiredApp->getAppointmentDate()->format('d/m/Y'), $expiredApp->getDoctor() ? $expiredApp->getDoctor()->getLastName() : 'N/A'));
                $pNotif->setActionUrl($this->generateUrl('payment_cnam_completed_bills'));
                $em->persist($pNotif);
            }
            $em->flush();
        }

        $page = $request->query->getInt('page', 1);
        $limit = 10;
        
        $filters = [
            'query' => $request->query->get('q'),
            'status' => $request->query->get('status'),
            'date' => $request->query->get('date'),
        ];

        $appointments = $appointmentRepository->findPaginatedFiltered($user, $filters, $page, $limit);
        $totalItems = $appointmentRepository->countFiltered($user, $filters);
        $maxPages = (int) ceil($totalItems / $limit);

        return $this->render('appointments/index.html.twig', [
            'appointments' => $appointments,
            'filters' => $filters,
            'currentPage' => $page,
            'maxPages' => $maxPages,
            'totalItems' => $totalItems
        ]);
    }

    #[Route('/new', name: 'appointments_new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function new(
        Request $request, 
        EntityManagerInterface $entityManager, 
        AppointmentRepository $appointmentRepository,
        \App\Service\RemsCalculatorService $remsCalculator,
        \App\Service\NotificationService $notificationService,
        \App\Service\AppointmentPredictorService $predictor
    ): Response
    {
        $appointment = new Appointment();
        
        /** @var User $user */
        $user = $this->getUser();
        if ($this->isGranted('ROLE_DOCTOR')) {
            $appointment->setDoctor($user);
        }

        $form = $this->createForm(AppointmentType::class, $appointment, ['is_edit' => false]);

        // Pre-fill patient if patientId is in query (from notifications)
        $patientId = $request->query->get('patientId');
        if ($patientId) {
            $patient = $entityManager->getRepository(User::class)->find($patientId);
            if ($patient) {
                $appointment->setPatient($patient);
                // Re-create form to reflect the change if necessary, 
                // but usually setting it on the entity before handleRequest is sufficient.
                $form->setData($appointment);
            }
        }

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Role-based status assignment
            if ($this->isGranted('ROLE_ADMIN') || $this->isGranted('ROLE_RECEPTIONIST') || $this->isGranted('ROLE_DOCTOR')) {
                $appointment->setStatus(Appointment::STATUS_CONFIRMED);
            } else {
                // Patient Case
                $appointment->setPatient($user);
                $appointment->setStatus(Appointment::STATUS_PENDING);
            }

            $doctor = $appointment->getDoctor();
            $patient = $appointment->getPatient();
            $date = $appointment->getAppointmentDate();
            $time = $appointment->getAppointmentTime();

            // 0. Past Date/Time Check ... (rest of checks)
            $appointmentDateTime = clone $date;
            $appointmentDateTime->setTime((int)$time->format('H'), (int)$time->format('i'));
            if ($appointmentDateTime < new \DateTime()) {
                $this->addFlash('error', 'You cannot schedule an appointment in the past.');
                return $this->render('appointments/new.html.twig', ['appointment' => $appointment, 'form' => $form->createView()]);
            }

            // 1. Doctor Double Booking Prevention (Skip if no doctor assigned yet)
            if ($doctor && $appointmentRepository->hasConflict($doctor->getId(), $date, $time)) {
                $this->addFlash('error', 'The selected doctor already has an appointment at this date and time.');
                return $this->render('appointments/new.html.twig', ['appointment' => $appointment, 'form' => $form->createView()]);
            }

            // 2. Patient Availability Check
            if ($patient && $appointmentRepository->hasPatientConflict($patient->getId(), $date, $time)) {
                $this->addFlash('error', 'The patient already has another appointment at this date and time.');
                return $this->render('appointments/new.html.twig', ['appointment' => $appointment, 'form' => $form->createView()]);
            }

            // 3. Score calculation (only for non-staff)
            if (!$this->isGranted('ROLE_STAFF')) {
                $score = $remsCalculator->calculate($appointment);
                $appointment->setUrgencyScore($score);
            } else {
                $score = 0; // Staff bookings don't use REMS triage
            }

            // 4. Calculate cancellation risk score & level
            $risk = $predictor->predict($appointment);
            $appointment->setCancellationRiskScore($risk['score']);
            $appointment->setRiskLevel($risk['level']);

            $entityManager->persist($appointment);

            // Notifications logic
            if ($appointment->getStatus() === Appointment::STATUS_PENDING && $doctor) {
                // Notify doctor about patient request
                $notif = new Notification();
                $notif->setUser($doctor);
                $notif->setTitle('Demande de Rendez-vous' . ($score > 0 ? ' (REMS: ' . $score . ')' : ''));
                $notif->setContent(sprintf('Le patient %s sollicite un RDV. Urgence: %s.', $patient ? $patient->getFullName() : 'N/A', $appointment->getUrgencyLevel()));
                $notif->setActionUrl($this->generateUrl('appointments_index', ['highlight' => $appointment->getId()]));
                $entityManager->persist($notif);
            } elseif ($appointment->getStatus() === Appointment::STATUS_CONFIRMED && $patient) {
                // Doctor/Admin/Receptionist confirmed it -> notify the patient
                $pNotif = new Notification();
                $pNotif->setUser($patient);
                $pNotif->setTitle('✅ Rendez-vous Confirmé');
                $pNotif->setContent(sprintf('Votre rendez-vous avec le Dr %s le %s à %s est confirmé.', $doctor ? $doctor->getLastName() : 'N/A', $date->format('d/m/Y'), $time->format('H:i')));
                $pNotif->setActionUrl($this->generateUrl('appointments_index', ['highlight' => $appointment->getId()]));
                $entityManager->persist($pNotif);
            }

            // Send Real-Time Notifications if confirmed
            if ($patient && $patient->getPhone() && $appointment->getStatus() === Appointment::STATUS_CONFIRMED) {
                $phone = $patient->getPhone();
                $msg = sprintf(
                    "Bonjour %s, votre rendez-vous avec le Dr %s est prévu pour le %s à %s. Merci de confirmer votre présence. - SmartCare",
                    $patient->getFullName(),
                    $doctor ? $doctor->getLastName() : 'N/A',
                    $date->format('d/m/Y'),
                    $time->format('H:i')
                );

                // Send both for testing purposes, or just SMS by default
                $notificationService->sendSms($phone, $msg);
                $notificationService->sendWhatsApp($phone, $msg);
            }

            // Send Real-Time Notifications if confirmed
            if ($patient && $patient->getPhone() && $appointment->getStatus() === Appointment::STATUS_CONFIRMED) {
                $phone = $patient->getPhone();
                $msg = sprintf(
                    "Bonjour %s, votre rendez-vous avec le Dr %s est prévu pour le %s à %s. Merci de confirmer votre présence. - SmartCare",
                    $patient->getFullName(),
                    $doctor ? $doctor->getLastName() : 'N/A',
                    $date->format('d/m/Y'),
                    $time->format('H:i')
                );

                // Send both for testing purposes, or just SMS by default
                $notificationService->sendSms($phone, $msg);
                $notificationService->sendWhatsApp($phone, $msg);
            }

            $entityManager->flush();

            $successMsg = 'Rendez-vous enregistré avec succès.';
            if (!$this->isGranted('ROLE_STAFF')) {
                $successMsg .= ' Score d\'urgence REMS: ' . $score;
            }
            $this->addFlash('success', $successMsg);
            return $this->redirectToRoute('appointments_index');
        }

        return $this->render('appointments/new.html.twig', [
            'appointment' => $appointment,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}/edit', name: 'appointments_edit', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_STAFF')]
    public function edit(
        Request $request, 
        Appointment $appointment, 
        EntityManagerInterface $entityManager, 
        AppointmentRepository $appointmentRepository,
        \App\Service\AppointmentPredictorService $predictor,
        \App\Service\NotificationService $notificationService
    ): Response
    {
        $originalStatus = $appointment->getStatus();

        $form = $this->createForm(AppointmentType::class, $appointment, ['is_edit' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $doctor = $appointment->getDoctor();
            $patient = $appointment->getPatient();
            $date = $appointment->getAppointmentDate();
            $time = $appointment->getAppointmentTime();

            // 0. Past Date/Time Check
            $appointmentDateTime = clone $date;
            $appointmentDateTime->setTime((int)$time->format('H'), (int)$time->format('i'));
            if ($appointmentDateTime < new \DateTime()) {
                $this->addFlash('error', 'You cannot update an appointment to a time in the past.');
                return $this->render('appointments/edit.html.twig', ['appointment' => $appointment, 'form' => $form->createView()]);
            }

            // 1. Doctor Double Booking Prevention
            if ($doctor && $appointmentRepository->hasConflict($doctor->getId(), $date, $time, $appointment->getId())) {
                $this->addFlash('error', 'The selected doctor already has an appointment at this date and time.');
                return $this->render('appointments/edit.html.twig', ['appointment' => $appointment, 'form' => $form->createView()]);
            }

            // 2. Patient Availability Check
            if ($patient && $appointmentRepository->hasPatientConflict($patient->getId(), $date, $time, $appointment->getId())) {
                $this->addFlash('error', 'The patient already has another appointment at this date and time.');
                return $this->render('appointments/edit.html.twig', ['appointment' => $appointment, 'form' => $form->createView()]);
            }

            // 3. Recalculate cancellation risk score & level
            $risk = $predictor->predict($appointment);
            $appointment->setCancellationRiskScore($risk['score']);
            $appointment->setRiskLevel($risk['level']);

            // --- STATE TRANSITION ALERT SYSTEM ---
            // Detect if editing transitioned this into the Confirmed state!
            $shouldSendConfirmationSms = ($originalStatus !== Appointment::STATUS_CONFIRMED && $appointment->getStatus() === Appointment::STATUS_CONFIRMED);

            $entityManager->flush();

            // Notify both parties of the update
            if ($doctor) {
                $n1 = new Notification();
                $n1->setUser($doctor);
                $n1->setTitle('Appointment Updated');
                $n1->setContent(sprintf('Your appointment with %s has been updated to %s.', $patient ? $patient->getFullName() : 'N/A', $date->format('Y-m-d')));
                $n1->setActionUrl($this->generateUrl('appointments_index', ['highlight' => $appointment->getId()]));
                $entityManager->persist($n1);
            }
            if ($patient) {
                $n2 = new Notification();
                $n2->setUser($patient);
                $n2->setTitle($shouldSendConfirmationSms ? '✅ Rendez-vous Confirmé' : 'Appointment Updated');
                $n2->setContent($shouldSendConfirmationSms ? 
                    sprintf('Votre rendez-vous avec le Dr %s est officiellement confirmé.', $doctor ? $doctor->getLastName() : 'N/A') :
                    sprintf('Your appointment with Dr. %s has been updated to %s.', $doctor ? $doctor->getLastName() : 'N/A', $date->format('Y-m-d'))
                );
                $n2->setActionUrl($this->generateUrl('appointments_index', ['highlight' => $appointment->getId()]));
                $entityManager->persist($n2);
            }
            $entityManager->flush();

            // Dispatch Real-Time SMS on Transition!
            if ($shouldSendConfirmationSms && $patient && $patient->getPhone()) {
                $phone = $patient->getPhone();
                $msg = sprintf(
                    "✅ Confirmation: Votre rendez-vous avec le Dr %s le %s à %s est maintenant confirmé. - SmartCare",
                    $doctor ? $doctor->getLastName() : 'N/A',
                    $date->format('d/m/Y'),
                    $time->format('H:i')
                );
                $notificationService->sendSms($phone, $msg);
                $notificationService->sendWhatsApp($phone, $msg);
            }

            $this->addFlash('success', 'Appointment updated successfully.');
            return $this->redirectToRoute('appointments_index');
        }

        return $this->render('appointments/edit.html.twig', [
            'appointment' => $appointment,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}/delete', name: 'appointments_delete', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_STAFF')]
    public function delete(Request $request, Appointment $appointment, EntityManagerInterface $entityManager): Response
    {
        $entityManager->remove($appointment);
        $entityManager->flush();
        $this->addFlash('success', 'Appointment deleted successfully.');

        return $this->redirectToRoute('appointments_index');
    }

    #[Route('/{id}/cancel', name: 'appointments_cancel', methods: ['POST'])]
    #[IsGranted('ROLE_STAFF')]
    public function cancel(Appointment $appointment, EntityManagerInterface $entityManager): Response
    {
        if ($appointment->getStatus() !== 'pending') {
            $this->addFlash('error', 'Only pending appointments can be cancelled.');
            return $this->redirectToRoute('appointments_index');
        }

        $appointment->setStatus('cancelled');
        
        // Notify parties
        if ($appointment->getDoctor()) {
            $notif = new Notification();
            $notif->setUser($appointment->getDoctor());
            $notif->setTitle('Appointment Cancelled by Admin');
            $notif->setContent(sprintf('The appointment with patient %s on %s has been cancelled by the administration.', $appointment->getPatient() ? $appointment->getPatient()->getFullName() : 'N/A', $appointment->getAppointmentDate()->format('Y-m-d')));
            $notif->setActionUrl($this->generateUrl('appointments_index', ['highlight' => $appointment->getId()]));
            $entityManager->persist($notif);
        }

        if ($appointment->getPatient()) {
            $pNotif = new Notification();
            $pNotif->setUser($appointment->getPatient());
            $pNotif->setTitle('Appointment Cancelled');
            $pNotif->setContent(sprintf('Your appointment with Dr. %s on %s has been cancelled by the administration.', $appointment->getDoctor() ? $appointment->getDoctor()->getLastName() : 'N/A', $appointment->getAppointmentDate()->format('Y-m-d')));
            $pNotif->setActionUrl($this->generateUrl('appointments_index', ['highlight' => $appointment->getId()]));
            $entityManager->persist($pNotif);
        }

        $entityManager->flush();
        $this->addFlash('success', 'Appointment has been cancelled and parties have been notified.');

        return $this->redirectToRoute('appointments_index');
    }

    #[Route('/{id}/request-cancel', name: 'appointments_request_cancel', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function requestCancellation(Appointment $appointment, UsersRepository $usersRepository, EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        if ($appointment->getPatient() !== $user) {
            throw $this->createAccessDeniedException('You can only request cancellation for your own appointments.');
        }

        // Notify Assigned Doctor (Admins are no longer notified per requirement)
        if ($appointment->getDoctor()) {
            $doctorNotif = new Notification();
            $doctorNotif->setUser($appointment->getDoctor());
            $doctorNotif->setTitle('Demande d\'annulation reçue');
            $doctorNotif->setContent(sprintf('Votre patient %s a demandé l\'annulation de son RDV du %s.', $user->getFullName(), $appointment->getAppointmentDate()->format('Y-m-d')));
            $doctorNotif->setActionUrl($this->generateUrl('appointments_index', ['highlight' => $appointment->getId()]));
            $entityManager->persist($doctorNotif);
        }

        $entityManager->flush();

        $this->addFlash('success', 'Cancellation request has been sent to the administration and your doctor.');
        return $this->redirectToRoute('appointments_index');
    }

    #[Route('/{id}/approve', name: 'appointments_approve', methods: ['POST'])]
    #[IsGranted('ROLE_STAFF')]
    public function approve(
        Appointment $appointment, 
        EntityManagerInterface $entityManager, 
        UsersRepository $usersRepository,
        \App\Service\NotificationService $notificationService
    ): Response
    {
        $user = $this->getUser();
        
        // Determine action by allowed roles (Both can set status directly to CONFIRMED and trigger SMS)
        if ($this->isGranted('ROLE_DOCTOR') || $this->isGranted('ROLE_RECEPTIONIST') || $this->isGranted('ROLE_ADMIN')) {
            $appointment->setStatus(Appointment::STATUS_CONFIRMED);
            
            // Notify Patient via System Notification
            $pNotif = new Notification();
            $pNotif->setUser($appointment->getPatient());
            $pNotif->setTitle('✅ Rendez-vous Confirmé');
            $pNotif->setContent(sprintf('Votre rendez-vous avec le Dr %s est officiellement confirmé.', $appointment->getDoctor() ? $appointment->getDoctor()->getLastName() : 'N/A'));
            $pNotif->setActionUrl($this->generateUrl('appointments_index', ['highlight' => $appointment->getId()]));
            $entityManager->persist($pNotif);

            // Cross-Notify Staff depending on who executed it
            if ($this->isGranted('ROLE_DOCTOR')) {
                // Doctor confirmed directly: Notify all receptionists
                $receptionists = $usersRepository->findByRole('ROLE_RECEPTIONIST');
                foreach ($receptionists as $receptionist) {
                    $notif = new Notification();
                    $notif->setUser($receptionist);
                    $notif->setTitle('📋 RDV Confirmé par Médecin');
                    $notif->setContent(sprintf('Le Dr %s a confirmé le RDV du patient %s.', $user->getLastName(), $appointment->getPatient() ? $appointment->getPatient()->getFullName() : 'N/A'));
                    $notif->setActionUrl($this->generateUrl('appointments_index', ['highlight' => $appointment->getId()]));
                    $entityManager->persist($notif);
                }
            } else if ($appointment->getDoctor()) {
                // Receptionist confirmed: Notify the doctor
                $dNotif = new Notification();
                $dNotif->setUser($appointment->getDoctor());
                $dNotif->setTitle('✅ RDV Confirmé par la Réception');
                $dNotif->setContent(sprintf('Le RDV avec le patient %s a été finalisé par la réception.', $appointment->getPatient() ? $appointment->getPatient()->getFullName() : 'N/A'));
                $dNotif->setActionUrl($this->generateUrl('appointments_index', ['highlight' => $appointment->getId()]));
                $entityManager->persist($dNotif);
            }
            
            $entityManager->flush();
            $this->addFlash('success', 'Rendez-vous officiellement confirmé et notifié.');

            // --- GLOBAL REAL-TIME SMS/WHATSAPP DISPATCH ---
            // Triggers regardless of who pressed "Approve"
            $patient = $appointment->getPatient();
            if ($patient && $patient->getPhone()) {
                $phone = $patient->getPhone();
                $msg = sprintf(
                    "✅ Confirmation: Votre rendez-vous avec le Dr %s le %s à %s est maintenant confirmé. - SmartCare",
                    $appointment->getDoctor() ? $appointment->getDoctor()->getLastName() : 'N/A',
                    $appointment->getAppointmentDate()->format('d/m/Y'),
                    $appointment->getAppointmentTime()->format('H:i')
                );
                $notificationService->sendSms($phone, $msg);
                $notificationService->sendWhatsApp($phone, $msg);
            }
        }
        
        return $this->redirectToRoute('appointments_index');
    }

    #[Route('/{id}/complete', name: 'appointments_complete', methods: ['POST'])]
    #[IsGranted('ROLE_STAFF')]
    public function complete(Appointment $appointment, EntityManagerInterface $entityManager): Response
    {
        if ($appointment->getStatus() !== Appointment::STATUS_CONFIRMED) {
            $this->addFlash('error', 'Seuls les rendez-vous confirmés peuvent être marqués comme terminés.');
            return $this->redirectToRoute('appointments_index');
        }

        $appointment->setStatus(Appointment::STATUS_COMPLETED);
        $entityManager->flush();

        // Notify patient that their appointment is completed and they can view/pay their bill
        $pNotif = new Notification();
        $pNotif->setUser($appointment->getPatient());
        $pNotif->setTitle('🧾 Facture Disponible');
        $pNotif->setContent(sprintf('Votre consultation avec le Dr %s est terminée. Votre facture est maintenant disponible pour paiement.', $appointment->getDoctor() ? $appointment->getDoctor()->getLastName() : 'N/A'));
        $pNotif->setActionUrl($this->generateUrl('payment_cnam_completed_bills'));
        $entityManager->persist($pNotif);
        $entityManager->flush();

        $this->addFlash('success', 'Le rendez-vous a été marqué comme terminé et la facture a été générée.');
        return $this->redirectToRoute('appointments_index');
    }

    #[Route('/{id}/decline', name: 'appointments_decline', methods: ['POST'])]
    #[IsGranted('ROLE_STAFF')]
    public function decline(Appointment $appointment, EntityManagerInterface $entityManager): Response
    {
        $appointment->setStatus(Appointment::STATUS_CANCELLED);
        
        $notif = new Notification();
        $notif->setUser($appointment->getPatient());
        $notif->setTitle('Rendez-vous Refusé');
        $notif->setContent('Désolé, votre demande de rendez-vous a été refusée ou doit être reportée.');
        $notif->setActionUrl($this->generateUrl('appointments_index', ['highlight' => $appointment->getId()]));
        $entityManager->persist($notif);
        
        $entityManager->flush();
        $this->addFlash('warning', 'Rendez-vous refusé.');
        return $this->redirectToRoute('appointments_index');
    }

    #[Route('/{id}/remind', name: 'appointments_remind', methods: ['POST'])]
    #[IsGranted('ROLE_STAFF')]
    public function remind(
        Appointment $appointment, 
        EntityManagerInterface $entityManager, 
        \App\Service\NotificationService $notificationService
    ): Response {
        $patient = $appointment->getPatient();
        if ($patient && $patient->getPhone()) {
            $msg = sprintf(
                "🚨 Rappel: Votre rendez-vous avec le Dr %s est prévu pour le %s à %s. Merci de nous confirmer votre présence. - SmartCare",
                $appointment->getDoctor() ? $appointment->getDoctor()->getLastName() : 'N/A',
                $appointment->getAppointmentDate()->format('d/m/Y'),
                $appointment->getAppointmentTime()->format('H:i')
            );

            $notificationService->sendSms($patient->getPhone(), $msg);
            $notificationService->sendWhatsApp($patient->getPhone(), $msg);

            $appointment->setConfirmationSent(true);
            $entityManager->flush();

            $this->addFlash('success', 'Rappel envoyé avec succès au patient ' . $patient->getFullName() . '.');
        } else {
            $this->addFlash('error', 'Le patient n\'a pas de numéro de téléphone enregistré.');
        }

        return $this->redirectToRoute('appointments_index');
    }

    #[Route('/{id}/no-show', name: 'appointments_no_show', methods: ['POST'])]
    #[IsGranted('ROLE_STAFF')]
    public function markNoShow(
        Appointment $appointment, 
        EntityManagerInterface $entityManager
    ): Response {
        $appointment->setStatus(Appointment::STATUS_NO_SHOW);
        $entityManager->flush();

        $this->addFlash('warning', 'Le rendez-vous a été marqué comme non honoré (No Show).');

        return $this->redirectToRoute('appointments_index');
    }

    #[Route('/calendar', name: 'appointments_calendar', methods: ['GET'])]
    public function calendar(): Response
    {
        return $this->render('appointments/calendar.html.twig');
    }

    #[Route('/api/events', name: 'appointments_api_events', methods: ['GET'])]
    public function apiEvents(AppointmentRepository $appointmentRepository): Response
    {
        $user = $this->getUser();
        $appointments = $appointmentRepository->findAllFilteredWithRelations($user);

        $events = [];
        foreach ($appointments as $appt) {
            $events[] = [
                'id' => $appt->getId(),
                'title' => sprintf('%s - %s', 
                    $appt->getPatient() ? $appt->getPatient()->getFullName() : 'Patient',
                    $appt->getService() ? $appt->getService()->getName() : 'Consultation'
                ),
                'start' => sprintf('%sT%s', 
                    $appt->getAppointmentDate()->format('Y-m-d'),
                    $appt->getAppointmentTime()->format('H:i:s')
                ),
                'url' => $this->isGranted('ROLE_STAFF') ? $this->generateUrl('appointments_edit', ['id' => $appt->getId()]) : null,
                'className' => 'event-status-' . $appt->getStatus(),
                'extendedProps' => [
                    'doctor' => $appt->getDoctor() ? $appt->getDoctor()->getFullName() : 'Unassigned',
                    'status' => $appt->getStatusLabel(),
                ]
            ];
        }

        return new JsonResponse($events);
    }
}
