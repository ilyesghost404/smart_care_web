<?php

namespace App\Controller;

use App\Entity\Appointment;
use App\Entity\ChatMessage;
use App\Entity\User;
use App\Service\AIChatAssistantService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/assistant-api')]
class AIChatController extends AbstractController
{
    #[Route('/chat', name: 'assistant_api_chat', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function chat(
        Request $request,
        AIChatAssistantService $chatService,
        EntityManagerInterface $em
    ): JsonResponse {
        /** @var User $user */
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['error' => 'Utilisateur non authentifié.'], 401);
        }

        $data = json_decode($request->getContent(), true);
        $messageText = trim($data['message'] ?? '');

        if (empty($messageText)) {
            return new JsonResponse(['error' => 'Message vide.'], 400);
        }

        // 1. Save user's message
        $userMsg = new ChatMessage();
        $userMsg->setUser($user);
        $userMsg->setContent($messageText);
        $userMsg->setRole(ChatMessage::ROLE_USER);
        $em->persist($userMsg);

        // 2. Generate answer
        $result = $chatService->answer($messageText, $user);

        // If automatic appointment creation is requested, insert it directly into the database!
        if (isset($result['action_type']) && $result['action_type'] === 'create_appointment') {
            $apptData = $result['appointment_data'];
            $docUser = null;

            // Retrieve doctors safely using findByRole() which correctly casts JSON roles to text
            $allDoctors = $em->getRepository(User::class)->findByRole('ROLE_DOCTOR');
            $doctors = [];
            foreach ($allDoctors as $doc) {
                if (stripos($doc->getFirstName(), 'oussema') !== false || stripos($doc->getLastName(), 'oussema') !== false) {
                    $doctors[] = $doc;
                }
            }
                
            if (!empty($doctors)) {
                $docUser = $doctors[0];
            } else {
                // Fallback to first doctor found
                if (!empty($allDoctors)) {
                    $docUser = $allDoctors[0];
                }
            }

            if ($docUser) {
                // Check if there's already an existing appointment for this doctor at the exact same date and time
                $apptDate = new \DateTime($apptData['date']);
                $apptTime = new \DateTime($apptData['time']);
                
                $conflict = $em->getRepository(Appointment::class)->findOneBy([
                    'doctor' => $docUser,
                    'appointmentDate' => $apptDate,
                    'appointmentTime' => $apptTime
                ]);

                if ($conflict) {
                    $result['response_text'] = sprintf(
                        "🇹🇳 **SmartCare Voice & Dialect Assistant :**\n\n" .
                        "⚠️ **Désolé !** El créneau hedha mta3 %s m3a Dr. **%s** dejà t9ayed 3and patient ekher (conflit d'horaire).\n\n" .
                        "💡 *Tnajem t9ayed fi wa9t akher walla techta9na fil messagerie !*",
                        $apptTime->format('H:i'),
                        $docUser->getLastName()
                    );
                    $result['navigation_target'] = '/appointments/new';
                    $result['navigation_label'] = '📅 Choisir autre heure';
                } else {
                    $appt = new Appointment();
                    $appt->setPatient($user);
                    $appt->setDoctor($docUser);
                    $appt->setAppointmentDate($apptDate);
                    $appt->setAppointmentTime($apptTime);
                    $appt->setStatus(Appointment::STATUS_PENDING);
                    $appt->setSymptoms($apptData['symptoms']);
                    $appt->setDescription($apptData['description']);
                    $appt->setUrgencyScore(5);
                    $appt->setCancellationRiskScore(10);
                    $appt->setRiskLevel('LOW');
                    
                    $em->persist($appt);
                    
                    // Update response_text dynamically with the matched Doctor name!
                    $result['response_text'] = sprintf(
                        "🇹🇳 **SmartCare Voice & Dialect Assistant :**\n\n" .
                        "🎉 **Mabrouk!** El rendez-vous mte3ek t9ayed tawa fil base de données mte3na m3a Dr. **%s** !\n\n" .
                        "📅 **Nharek :** %s\n" .
                        "⏰ **M3a :** %s\n" .
                        "🏥 **Symptômes :** %s\n\n" .
                        "💡 *Tnajem tchouf el rendez-vous mte3ek tawa fil liste mte3ek !*",
                        $docUser->getFirstName() . ' ' . $docUser->getLastName(),
                        $apptDate->format('d/m/Y'),
                        $apptTime->format('H:i'),
                        $apptData['symptoms']
                    );
                }
            }
        }

        // 3. Save assistant's answer
        $botMsg = new ChatMessage();
        $botMsg->setUser($user);
        $botMsg->setContent($result['response_text']);
        $botMsg->setRole(ChatMessage::ROLE_BOT);
        
        $metadata = [];
        if ($result['navigation_target']) {
            $metadata['navigation_target'] = $result['navigation_target'];
            $metadata['navigation_label'] = $result['navigation_label'];
        }
        $botMsg->setMetadata($metadata);
        
        $em->persist($botMsg);
        $em->flush();

        return new JsonResponse([
            'response' => $result['response_text'],
            'navigation_target' => $result['navigation_target'],
            'navigation_label' => $result['navigation_label'],
            'message_id' => (string) $botMsg->getId()
        ]);
    }
}
