<?php

namespace App\Controller;

use App\Entity\Notification;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/patient')]
#[IsGranted('ROLE_PATIENT')]
class PatientEmergencyController extends AbstractController
{
    #[Route('/emergency/location', name: 'api_patient_emergency_location', methods: ['POST'])]
    public function emergencyLocation(Request $request, EntityManagerInterface $entityManager): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return new JsonResponse(['success' => false, 'message' => 'Payload JSON invalide.'], 400);
        }

        $csrfToken = (string) ($data['_token'] ?? '');
        if (!$this->isCsrfTokenValid('emergency_location', $csrfToken)) {
            return new JsonResponse(['success' => false, 'message' => 'Jeton CSRF invalide.'], 403);
        }

        $latitude = $data['latitude'] ?? null;
        $longitude = $data['longitude'] ?? null;
        $accuracy = $data['accuracy'] ?? null;

        if (!is_numeric($latitude) || !is_numeric($longitude)) {
            return new JsonResponse(['success' => false, 'message' => 'Latitude/Longitude invalides.'], 400);
        }

        $lat = (float) $latitude;
        $lng = (float) $longitude;
        $acc = is_numeric($accuracy) ? (float) $accuracy : null;

        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            return new JsonResponse(['success' => false, 'message' => 'Coordonnées hors limites.'], 400);
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['success' => false, 'message' => 'Utilisateur non authentifié.'], 403);
        }

        $patientRecord = $user->getPatientRecord();
        if (!$patientRecord) {
            return new JsonResponse(['success' => false, 'message' => 'Aucun dossier patient associé.'], 400);
        }

        $doctors = $patientRecord->getDoctors();
        if ($doctors->isEmpty()) {
            return new JsonResponse(['success' => false, 'message' => 'Aucun médecin assigné pour alerte urgence.'], 400);
        }

        $mapsUrl = sprintf('https://maps.google.com/?q=%F,%F', $lat, $lng);
        $patientName = $user->getFullName();
        $patientPhone = $user->getPhone() ?: 'N/A';
        $precisionText = $acc !== null ? sprintf(' (précision ± %.0f m)', $acc) : '';

        $notified = 0;
        foreach ($doctors as $doctorProfile) {
            $doctorUser = $doctorProfile->getUser();
            if (!$doctorUser instanceof User) {
                continue;
            }

            $notification = new Notification();
            $notification->setUser($doctorUser);
            $notification->setTitle('🚨 Alerte urgence patient');
            $notification->setContent(sprintf(
                'Le patient %s a partagé sa localisation d’urgence%s. Tél: %s. Position: %.6f, %.6f.',
                $patientName,
                $precisionText,
                $patientPhone,
                $lat,
                $lng
            ));
            $notification->setActionUrl($mapsUrl);
            $entityManager->persist($notification);
            ++$notified;
        }

        $entityManager->flush();

        return new JsonResponse([
            'success' => true,
            'message' => 'Alerte d’urgence envoyée avec succès.',
            'maps_url' => $mapsUrl,
            'notified_doctors' => $notified,
        ]);
    }
}

