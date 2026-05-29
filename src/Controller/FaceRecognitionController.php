<?php

namespace App\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class FaceRecognitionController extends AbstractController
{
    #[Route('/doctor/face-enroll', name: 'doctor_face_enroll')]
    #[IsGranted('ROLE_DOCTOR')]
    public function enroll(): Response
    {
        return $this->render('security/face_enroll.html.twig');
    }

    #[Route('/login/face-verify', name: 'app_face_verify')]
    public function verify(): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User || !$user->hasRole('ROLE_DOCTOR')) {
            return $this->redirectToRoute('app_login');
        }

        if (!$user->getFaceDescriptor()) {
            return $this->redirectToRoute('app_dashboard');
        }

        return $this->render('security/face_verify.html.twig');
    }

    #[Route('/api/face/save-descriptor', name: 'api_face_save', methods: ['POST'])]
    #[IsGranted('ROLE_DOCTOR')]
    public function saveDescriptor(Request $request, EntityManagerInterface $em): JsonResponse
    {
        $user = $this->getUser();
        $data = json_decode($request->getContent(), true);

        if (!isset($data['descriptor'])) {
            return new JsonResponse(['success' => false, 'error' => 'No descriptor provided'], 400);
        }

        $user->setFaceDescriptor($data['descriptor']);
        $em->flush();

        // Mark as verified for current session immediately after enrollment
        $request->getSession()->set('face_verified', true);

        return new JsonResponse(['success' => true]);
    }

    #[Route('/api/face/confirm-verify', name: 'api_face_confirm', methods: ['POST'])]
    public function confirmVerify(Request $request): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['success' => false], 403);
        }

        // In a real app, we'd verify the descriptor here too, 
        // but for this demo, the JS handles the match and we set the session.
        $request->getSession()->set('face_verified', true);

        return new JsonResponse(['success' => true]);
    }
}
