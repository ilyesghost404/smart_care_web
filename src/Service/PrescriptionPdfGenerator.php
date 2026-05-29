<?php

namespace App\Service;

use App\Entity\Prescription;
use Dompdf\Dompdf;
use Dompdf\Options;
use Twig\Environment;

class PrescriptionPdfGenerator
{
    public function __construct(private Environment $twig)
    {
    }

    public function generate(Prescription $prescription): string
    {
        $pdfOptions = new Options();
        $pdfOptions->set('defaultFont', 'Arial');
        $pdfOptions->set('isRemoteEnabled', true);
        $pdfOptions->set('isHtml5ParserEnabled', true);

        $dompdf = new Dompdf($pdfOptions);
        $html = $this->twig->render('patient_care/prescription_pdf.html.twig', [
            'prescription' => $prescription,
        ]);

        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    public function buildFileName(Prescription $prescription): string
    {
        return sprintf(
            'Ordonnance_%s_%s.pdf',
            $prescription->getPatient()?->getLastName() ?? 'Patient',
            $prescription->getIssuedAt()?->format('d-m-Y') ?? (new \DateTime())->format('d-m-Y')
        );
    }
}

