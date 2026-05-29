<?php

namespace App\Controller;

use App\Entity\Prescription;
use App\Repository\PrescriptionRepository;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/export')]
class PrescriptionExportController extends AbstractController
{
    #[Route('/prescription/{id}/pdf', name: 'patient_care_prescription_pdf', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function exportPdf(Prescription $prescription): Response
    {
        // Security check: only the doctor who issued it or the patient it belongs to (or admin) can see it
        $user = $this->getUser();
        if (!$this->isGranted('ROLE_ADMIN') && 
            $prescription->getDoctor() !== $user && 
            $prescription->getPatient() !== $user) {
            throw $this->createAccessDeniedException('Vous n\'avez pas accès à cette ordonnance.');
        }

        // Configure Dompdf
        $pdfOptions = new Options();
        $pdfOptions->set('defaultFont', 'Arial');
        $pdfOptions->set('isRemoteEnabled', true);
        $pdfOptions->set('isHtml5ParserEnabled', true);

        $dompdf = new Dompdf($pdfOptions);

        // Render the view
        $html = $this->renderView('patient_care/prescription_pdf.html.twig', [
            'prescription' => $prescription,
        ]);

        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        // Output the generated PDF
        $fileName = sprintf(
            "Ordonnance_%s_%s.pdf",
            $prescription->getPatient()->getLastName(),
            $prescription->getIssuedAt()->format('d-m-Y')
        );

        return new Response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('inline; filename="%s"', $fileName),
        ]);
    }
}
