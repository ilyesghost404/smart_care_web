<?php

namespace App\Controller;

use App\Entity\ChatMessage;
use App\Entity\Notification;
use App\Entity\User;
use App\Repository\ChatMessageRepository;
use App\Repository\UsersRepository;
use App\Service\SymptomAnalyzerService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/assistant')]
class AssistantController extends AbstractController
{
    #[Route('/', name: 'assistant_index', methods: ['GET'])]
    #[IsGranted('ROLE_PATIENT')]
    public function index(ChatMessageRepository $chatRepo): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        $messages = $chatRepo->findConversation($user);

        return $this->render('assistant/index.html.twig', [
            'messages' => $messages,
        ]);
    }

    #[Route('/analyze', name: 'assistant_analyze', methods: ['POST'])]
    #[IsGranted('ROLE_PATIENT')]
    public function analyze(
        Request $request,
        SymptomAnalyzerService $analyzer,
        ChatMessageRepository $chatRepo,
        EntityManagerInterface $em
    ): JsonResponse {
        /** @var User $user */
        $user = $this->getUser();

        $data = json_decode($request->getContent(), true);
        $text = trim($data['message'] ?? '');

        if (empty($text)) {
            return new JsonResponse(['error' => 'Message vide.'], 400);
        }

        // Save user message
        $userMsg = new ChatMessage();
        $userMsg->setUser($user);
        $userMsg->setContent($text);
        $userMsg->setRole(ChatMessage::ROLE_USER);
        $em->persist($userMsg);

        // Analyze
        $result = $analyzer->analyze($text);

        // Save bot response
        $botMsg = new ChatMessage();
        $botMsg->setUser($user);
        $botMsg->setContent($result['response_text']);
        $botMsg->setRole(ChatMessage::ROLE_BOT);
        $botMsg->setMetadata([
            'matches' => $result['matches'],
            'is_emergency' => $result['is_emergency'],
            'top_specialization' => $result['top_specialization'],
            'max_urgency' => $result['max_urgency'],
        ]);
        $em->persist($botMsg);
        $em->flush();

        return new JsonResponse([
            'response' => $result['response_text'],
            'matches' => $result['matches'],
            'is_emergency' => $result['is_emergency'],
            'top_specialization' => $result['top_specialization'],
            'max_urgency' => $result['max_urgency'],
            'bot_message_id' => (string) $botMsg->getId(),
        ]);
    }

    /**
     * Emergency flow: sends the analysis to the assigned doctor for verification.
     * Doctor receives a notification. Once they verify, receptionist gets notified to book.
     */
    #[Route('/send-to-doctor', name: 'assistant_send_to_doctor', methods: ['POST'])]
    #[IsGranted('ROLE_PATIENT')]
    public function sendToDoctor(
        Request $request,
        UsersRepository $usersRepository,
        EntityManagerInterface $em
    ): JsonResponse {
        /** @var User $user */
        $user = $this->getUser();

        $data = json_decode($request->getContent(), true);
        $symptoms = $data['symptoms'] ?? '';
        $specialization = $data['specialization'] ?? '';
        $urgency = (int) ($data['urgency'] ?? 0);
        $isEmergency = (bool) ($data['is_emergency'] ?? false);

        // Find the patient's assigned doctor, or find any doctor matching the specialization
        $doctor = $user->getAssignedDoctor();

        if (!$doctor) {
            // Find any doctor with ROLE_DOCTOR
            $doctors = $usersRepository->findByRole('ROLE_DOCTOR');
            $doctor = !empty($doctors) ? $doctors[0] : null;
        }

        if (!$doctor) {
            return new JsonResponse(['error' => 'Aucun médecin disponible pour le moment.'], 404);
        }

        $urgencyLabel = match (true) {
            $urgency >= 8 => '🔴 CRITIQUE',
            $urgency >= 5 => '🟠 ÉLEVÉE',
            $urgency >= 3 => '🟡 MODÉRÉE',
            default => '🟢 FAIBLE',
        };

        // Notify the doctor
        $notif = new Notification();
        $notif->setUser($doctor);
        $notif->setTitle($isEmergency
            ? '🚨 URGENCE — Analyse symptômes patient'
            : '🧠 Analyse symptômes — Vérification requise'
        );
        $notif->setContent(sprintf(
            "Le patient %s a utilisé l'assistant intelligent.\n\nSymptômes : %s\nSpécialisation suggérée : %s\nUrgence : %s\n\n➡️ Veuillez vérifier et confirmer pour la prise de rendez-vous.",
            $user->getFullName(),
            $symptoms,
            $specialization,
            $urgencyLabel
        ));
        $notif->setActionUrl($this->generateUrl('assistant_verify', ['patientId' => $user->getId(), 'highlight' => $user->getId()]));
        $em->persist($notif);
        $em->flush();

        // Save a bot confirmation message
        $confirmMsg = new ChatMessage();
        $confirmMsg->setUser($user);
        $confirmMsg->setContent(sprintf(
            "✅ Votre analyse a été envoyée au Dr. %s pour vérification. Vous recevrez une notification une fois la vérification effectuée.",
            $doctor->getLastName()
        ));
        $confirmMsg->setRole(ChatMessage::ROLE_BOT);
        $em->persist($confirmMsg);
        $em->flush();

        return new JsonResponse([
            'success' => true,
            'doctor_name' => $doctor->getFullName(),
            'confirmation_text' => $confirmMsg->getContent(),
        ]);
    }

    /**
     * Doctor verifies the symptom analysis → notifies receptionists to book.
     */
    #[Route('/verify/{patientId}', name: 'assistant_verify', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_DOCTOR')]
    public function verify(
        string $patientId,
        Request $request,
        UsersRepository $usersRepository,
        EntityManagerInterface $em
    ): Response {
        $patient = $usersRepository->find($patientId);
        if (!$patient) {
            throw $this->createNotFoundException('Patient introuvable.');
        }

        if ($request->isMethod('POST')) {
            $action = $request->request->get('action'); // 'approve' or 'decline'

            if ($action === 'approve') {
                // Notify all receptionists
                $receptionists = $usersRepository->findByRole('ROLE_RECEPTIONIST');
                foreach ($receptionists as $receptionist) {
                    $notif = new Notification();
                    $notif->setUser($receptionist);
                    $notif->setTitle('📋 Rendez-vous à planifier');
                    $notif->setContent(sprintf(
                        "Le Dr. %s a vérifié l'analyse du patient %s. Veuillez planifier un rendez-vous.",
                        $this->getUser()->getLastName(),
                        $patient->getFullName()
                    ));
                    $notif->setActionUrl($this->generateUrl('appointments_new', ['patientId' => $patient->getId()]));
                    $em->persist($notif);
                }

                // Notify the patient
                $patientNotif = new Notification();
                $patientNotif->setUser($patient);
                $patientNotif->setTitle('✅ Analyse vérifiée par votre médecin');
                $patientNotif->setContent(sprintf(
                    "Le Dr. %s a confirmé votre analyse. La réception va planifier votre rendez-vous.",
                    $this->getUser()->getLastName()
                ));
                $patientNotif->setActionUrl($this->generateUrl('appointments_index', ['highlight' => 'latest']));
                $em->persist($patientNotif);

                $em->flush();

                $this->addFlash('success', 'Analyse approuvée. La réception a été notifiée pour planifier le rendez-vous.');
            } else {
                // Notify the patient of decline
                $patientNotif = new Notification();
                $patientNotif->setUser($patient);
                $patientNotif->setTitle('ℹ️ Analyse non urgente');
                $patientNotif->setContent(sprintf(
                    "Le Dr. %s a examiné votre analyse et estime qu'un rendez-vous n'est pas nécessaire pour le moment. N'hésitez pas à consulter si les symptômes persistent.",
                    $this->getUser()->getLastName()
                ));
                $patientNotif->setActionUrl($this->generateUrl('assistant_index'));
                $em->persist($patientNotif);
                $em->flush();

                $this->addFlash('info', 'Analyse refusée. Le patient a été notifié.');
            }

            return $this->redirectToRoute('app_dashboard');
        }

        // GET: show verification page
        // Fetch the patient's recent chat messages for context
        $chatRepo = $em->getRepository(ChatMessage::class);
        $recentMessages = $chatRepo->findConversation($patient);

        return $this->render('assistant/verify.html.twig', [
            'patient' => $patient,
            'messages' => $recentMessages,
        ]);
    }

    /**
     * Clear chat history for the current user.
     */
    #[Route('/clear', name: 'assistant_clear', methods: ['POST'])]
    #[IsGranted('ROLE_PATIENT')]
    public function clear(ChatMessageRepository $chatRepo, EntityManagerInterface $em): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $chatRepo->clearForUser($user);

        return new JsonResponse(['success' => true]);
    }
}
