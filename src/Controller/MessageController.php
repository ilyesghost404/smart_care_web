<?php

namespace App\Controller;

use App\Entity\Message;
use App\Entity\Notification;
use App\Entity\User;
use App\Form\MessageType;
use App\Repository\MessageRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

#[Route('/messages')]
class MessageController extends AbstractController
{
    /**
     * Get allowed contacts (User objects) based on the current user's profile.
     */
    private function getAllowedContacts(User $user, EntityManagerInterface $em): array
    {
        $contacts = [];

        // Admins can talk to everyone
        if ($user->hasRole('ROLE_ADMIN')) {
            $allUsers = $em->getRepository(User::class)->findAll();
            foreach ($allUsers as $u) {
                if ($u->getId() !== $user->getId()) {
                    $contacts[(string) $u->getId()] = $u;
                }
            }
            return $contacts;
        }

        // 1. Assignment-based contacts (ManyToMany profiles)
        if ($user->hasRole('ROLE_DOCTOR')) {
            // From many-to-many profiles
            if ($user->getDoctorProfile()) {
                foreach ($user->getDoctorProfile()->getPatients() as $patientRecord) {
                    $patientUser = $patientRecord->getUser();
                    if ($patientUser) {
                        $contacts[(string) $patientUser->getId()] = $patientUser;
                    }
                }
            }

            // From direct assignedDoctor relation on User
            $assignedPatients = $em->getRepository(User::class)->findBy(['assignedDoctor' => $user]);
            foreach ($assignedPatients as $p) {
                $contacts[(string) $p->getId()] = $p;
            }
        }

        if ($user->hasRole('ROLE_PATIENT') && $user->getPatientRecord()) {
            foreach ($user->getPatientRecord()->getDoctors() as $doctor) {
                $doctorUser = $doctor->getUser();
                if ($doctorUser) {
                    $contacts[(string) $doctorUser->getId()] = $doctorUser;
                }
            }
        }

        // 2. Appointment-based contacts (Current and future consultations)
        if ($user->hasRole('ROLE_DOCTOR')) {
            foreach ($user->getAppointmentsAsDoctor() as $appt) {
                $p = $appt->getPatient();
                if ($p && $p->getId() !== $user->getId()) {
                    $contacts[(string) $p->getId()] = $p;
                }
            }
        }

        if ($user->hasRole('ROLE_PATIENT')) {
            foreach ($user->getAppointmentsAsPatient() as $appt) {
                $d = $appt->getDoctor();
                if ($d && $d->getId() !== $user->getId()) {
                    $contacts[(string) $d->getId()] = $d;
                }
            }
            
            // 3. Directly assigned doctor (Messaging link)
            if ($user->getAssignedDoctor()) {
                $assignedDoctor = $user->getAssignedDoctor();
                $contacts[(string) $assignedDoctor->getId()] = $assignedDoctor;
            }
        }

        return $contacts;
    }

    #[Route('/', name: 'messages_inbox', methods: ['GET'])]
    public function index(MessageRepository $messageRepository, EntityManagerInterface $em): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        $allowedContacts = $this->getAllowedContacts($user, $em);
        $activeConversationsRaw = $messageRepository->getContacts($user);
        
        $activeConversations = [];
        foreach ($activeConversationsRaw as $c) {
            $otherId = ($c['senderId'] == $user->getId()) ? $c['receiverId'] : $c['senderId'];
            $otherIdStr = (string) $otherId;
            if (!isset($activeConversations[$otherIdStr])) {
                $otherUser = $em->getRepository(User::class)->find($otherId);
                if ($otherUser) {
                    $activeConversations[$otherIdStr] = $otherUser;
                }
            }
        }

        $inboxContacts = [];
        foreach ($allowedContacts as $id => $c) { $inboxContacts[$id] = $c; }
        foreach ($activeConversations as $id => $c) { $inboxContacts[$id] = $c; }

        return $this->render('messages/index.html.twig', [
            'contacts' => $inboxContacts,
        ]);
    }

    #[Route('/chat/{otherUser}', name: 'messages_chat', methods: ['GET', 'POST'])]
    public function chat(Request $request, User $otherUser, MessageRepository $messageRepository, EntityManagerInterface $em): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        // Mark incoming messages as read
        $messageRepository->markAsRead($otherUser, $user);
        $history = $messageRepository->getConversationHistory($user, $otherUser);

        $message = new Message();
        $message->setSender($user);
        $message->setReceiver($otherUser);
        
        $form = $this->createForm(MessageType::class, $message);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($message);

            $notification = new Notification();
            $notification->setUser($otherUser);
            $notification->setTitle('New Message');
            $notification->setContent('You have received a new message from ' . $user->getFullName() . '.');
            $notification->setActionUrl($this->generateUrl('messages_chat', ['otherUser' => $user->getId(), 'msg' => $message->getId()]));
            $em->persist($notification);

            $em->flush();

            return $this->redirectToRoute('messages_chat', ['otherUser' => $otherUser->getId()]);
        }

        return $this->render('messages/chat.html.twig', [
            'otherUser' => $otherUser,
            'history' => $history,
            'form' => $form->createView()
        ]);
    }

    #[Route('/chat/{otherUser}/upload-voice', name: 'messages_chat_voice', methods: ['POST'])]
    public function uploadVoice(Request $request, User $otherUser, EntityManagerInterface $em): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Unauthorized'], 403);
        }

        $file = $request->files->get('audio');
        if (!$file) {
            return new JsonResponse(['error' => 'No file uploaded'], 400);
        }

        $fileName = 'voice_' . uniqid() . '.webm';
        $file->move($this->getParameter('kernel.project_dir') . '/public/uploads/voices', $fileName);

        $message = new Message();
        $message->setSender($user);
        $message->setReceiver($otherUser);
        $message->setContent('[Vocal]');
        $message->setAudioPath('uploads/voices/' . $fileName);

        $em->persist($message);

        // Notify
        $notification = new Notification();
        $notification->setUser($otherUser);
        $notification->setTitle('Nouveau message vocal');
        $notification->setContent($user->getFullName() . ' vous a envoyé un message vocal.');
        $notification->setActionUrl($this->generateUrl('messages_chat', ['otherUser' => $user->getId()]));
        $em->persist($notification);

        $em->flush();

        return new JsonResponse([
            'success' => true,
            'id' => $message->getId(),
            'audioPath' => '/' . $message->getAudioPath()
        ]);
    }

    #[Route('/chat/{otherUser}/sync', name: 'messages_chat_sync', methods: ['GET'])]
    public function sync(User $otherUser, MessageRepository $messageRepository, Request $request, EntityManagerInterface $em): Response
    {
        $user = $this->getUser();

        $since = $request->query->get('since');
        $messages = $messageRepository->getMessagesSince($user, $otherUser, $since);
        
        $data = [];
        foreach ($messages as $msg) {
            $data[] = [
                'id' => $msg->getId(),
                'senderId' => $msg->getSender()->getId(),
                'content' => $msg->getContent(),
                'audioPath' => $msg->getAudioPath() ? '/' . $msg->getAudioPath() : null,
                'sentAt' => $msg->getSentAt()->format('H:i, M d'),
                'isRead' => $msg->isRead()
            ];
        }

        return new JsonResponse($data);
    }

    public function unreadCount(MessageRepository $messageRepository): Response
    {
        return new Response((string)$messageRepository->getUnreadCount($this->getUser()));
    }

    #[Route('/latest', name: 'messages_latest', methods: ['GET'], priority: 10)]
    public function latest(MessageRepository $messageRepository): Response
    {
        $user = $this->getUser();
        return $this->render('messages/_dropdown_content.html.twig', [
            'conversations' => $messageRepository->getLatestConversations($user, 5),
            'unread_count' => $messageRepository->getUnreadCount($user),
        ]);
    }

    #[Route('/delete/{id}/{mode}', name: 'messages_delete', methods: ['POST'])]
    public function delete(Message $message, string $mode, EntityManagerInterface $em): JsonResponse
    {
        $user = $this->getUser();
        
        // Security check: User must be sender or receiver
        if ($message->getSender() !== $user && $message->getReceiver() !== $user) {
            return new JsonResponse(['error' => 'Unauthorized'], 403);
        }

        if ($mode === 'everyone') {
            // Only sender can delete for everyone
            if ($message->getSender() !== $user) {
                return new JsonResponse(['error' => 'Only the sender can delete for everyone'], 403);
            }
            
            // Delete audio file if exists
            if ($message->getAudioPath()) {
                $fullPath = $this->getParameter('kernel.project_dir') . '/public/' . $message->getAudioPath();
                if (file_exists($fullPath)) {
                    unlink($fullPath);
                }
            }
            
            $em->remove($message);
        } else {
            // Delete for 'me'
            if ($message->getSender() === $user) {
                $message->setDeletedBySender(true);
            } else {
                $message->setDeletedByReceiver(true);
            }
        }

        $em->flush();

        return new JsonResponse(['success' => true]);
    }
}
