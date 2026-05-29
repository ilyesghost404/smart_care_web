<?php

namespace App\Controller;

use App\Entity\Notification;
use App\Repository\NotificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/notifications')]
#[IsGranted('ROLE_USER')]
class NotificationController extends AbstractController
{
    #[Route('/', name: 'notifications_index', methods: ['GET'])]
    public function index(NotificationRepository $notificationRepository): Response
    {
        return $this->render('notifications/index.html.twig', [
            'notifications' => $notificationRepository->getUserNotifications($this->getUser()),
        ]);
    }

    #[Route('/{id}/read', name: 'notifications_mark_read', methods: ['POST'])]
    public function markAsRead(string $id, NotificationRepository $notificationRepository, EntityManagerInterface $em): Response
    {
        $notification = $notificationRepository->find($id);

        if (!$notification || $notification->getUser() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        $notification->setIsRead(true);
        $em->flush();

        return new JsonResponse(['status' => 'success']);
    }

    #[Route('/{id}/go', name: 'notifications_redirect', methods: ['GET'])]
    public function readAndRedirect(string $id, NotificationRepository $notificationRepository, EntityManagerInterface $em): Response
    {
        $notification = $notificationRepository->find($id);

        if (!$notification || $notification->getUser() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        $notification->setIsRead(true);
        $em->flush();

        $url = $notification->getActionUrl();
        if (!$url) {
            return $this->redirectToRoute('notifications_index');
        }

        return $this->redirect($url);
    }

    #[Route('/mark-all-read', name: 'notifications_mark_all_read', methods: ['POST'])]
    public function markAllAsRead(NotificationRepository $notificationRepository): Response
    {
        $notificationRepository->markAllAsRead($this->getUser());
        return $this->redirectToRoute('notifications_index');
    }

    /**
     * Helper action for the sidebar badge
     */
    public function unreadCount(NotificationRepository $notificationRepository): Response
    {
        return new Response($notificationRepository->getUnreadCount($this->getUser()));
    }

    /**
     * Helper action for the navbar dropdown bell
     */
    #[Route('/latest', name: 'notifications_latest', methods: ['GET'])]
    public function getLatest(NotificationRepository $notificationRepository): Response
    {
        $user = $this->getUser();
        return $this->render('notifications/_dropdown_content.html.twig', [
            'notifications' => $notificationRepository->getUserNotifications($user, 5),
            'unread_count' => $notificationRepository->getUnreadCount($user),
        ]);
    }
}
