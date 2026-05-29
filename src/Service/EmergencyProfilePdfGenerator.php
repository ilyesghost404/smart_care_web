<?php

namespace App\Service;

use App\Entity\User;
use Knp\Snappy\Pdf;
use Twig\Environment;

class EmergencyProfilePdfGenerator
{
    public function __construct(
        private Environment $twig,
        private Pdf $snappy
    ) {
    }

    /**
     * Generates the Emergency Medical Profile PDF.
     *
     * @param User $patient The patient user
     * @param array $activePrescriptions List of active Prescription entities
     * @return string The binary PDF content
     */
    public function generate(User $patient, array $activePrescriptions): string
    {
        $age = null;
        if ($patient->getPatientRecord() && $patient->getPatientRecord()->getDateOfBirth()) {
            $age = $patient->getPatientRecord()->getDateOfBirth()->diff(new \DateTime())->y;
        }

        $html = $this->twig->render('pdf/emergency_profile.html.twig', [
            'patient' => $patient,
            'prescriptions' => $activePrescriptions,
            'date' => new \DateTime(),
            'age' => $age,
        ]);

        return $this->snappy->getOutputFromHtml($html, [
            'page-size' => 'A4',
            'orientation' => 'Portrait',
            'margin-top' => '10mm',
            'margin-bottom' => '10mm',
            'margin-left' => '10mm',
            'margin-right' => '10mm',
            'encoding' => 'utf-8',
            'no-outline' => true,
        ]);
    }
}
