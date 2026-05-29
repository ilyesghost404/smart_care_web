<?php
 
namespace App\Service;
 
use App\Entity\Document;
use App\Entity\MedicalRecord;
use App\Entity\Prescription;
use App\Entity\User;
use Knp\Snappy\Pdf;
use Twig\Environment;
 
class DoctorPatientBundlePdfGenerator
{
    public function __construct(
        private Environment $twig,
        private BundleTranslationService $translationService,
        private Pdf $snappy
    ) {
    }
 
    /**
     * @param MedicalRecord[] $records
     * @param Prescription[] $prescriptions
     * @param Document[] $documents
     */
    public function buildPayload(User $patient, User $doctor, array $records, array $prescriptions, array $documents): array
    {
        return [
            'patient_name' => $patient->getFullName(),
            'doctor_name' => $doctor->getFullName(),
            'generated_at' => (new \DateTime())->format(\DateTimeInterface::ATOM),
            'records' => array_map(fn(MedicalRecord $r) => [
                'created_at' => $r->getCreatedAt()?->format('d/m/Y H:i') ?? '-',
                'diagnosis' => $r->getDiagnosis() ?? '-',
                'notes' => $r->getNotes() ?? '-',
            ], $records),
            'prescriptions' => array_map(fn(Prescription $p) => [
                'issued_at' => $p->getIssuedAt()?->format('d/m/Y') ?? '-',
                'medication' => $p->getMedication() ?? '-',
                'dosage' => $p->getDosage() ?? '-',
                'instructions' => $p->getInstructions() ?? '-',
            ], $prescriptions),
            'documents' => array_map(fn(Document $d) => [
                'created_at' => $d->getCreatedAt()?->format('d/m/Y H:i') ?? '-',
                'file_name' => $d->getFileName() ?? '-',
                'mime_type' => $d->getMimeType() ?? '-',
                'status' => $d->getStatus() ?? '-',
            ], $documents),
        ];
    }
 
    public function generateFromPayload(array $payload, string $lang = 'fr'): string
    {
        $lang = in_array($lang, ['fr', 'en', 'ar'], true) ? $lang : 'fr';
        $translatedPayload = $this->translationService->translatePayload($payload, $lang);
        $labels = $this->translationService->labels($lang);
 
        $generatedAt = new \DateTime($translatedPayload['generated_at'] ?? 'now');
        $html = $this->twig->render('patient_care/doctor_bundle_pdf.html.twig', [
            'labels' => $labels,
            'lang' => $lang,
            'patient_name' => $translatedPayload['patient_name'] ?? '-',
            'doctor_name' => $translatedPayload['doctor_name'] ?? '-',
            'records' => $translatedPayload['records'] ?? [],
            'prescriptions' => $translatedPayload['prescriptions'] ?? [],
            'documents' => $translatedPayload['documents'] ?? [],
            'generated_at' => $generatedAt,
        ]);
 
        return $this->renderPdf($html);
    }
 
    /**
     * @param MedicalRecord[] $records
     * @param Prescription[] $prescriptions
     * @param Document[] $documents
     */
    public function generate(User $patient, User $doctor, array $records, array $prescriptions, array $documents): string
    {
        $payload = $this->buildPayload($patient, $doctor, $records, $prescriptions, $documents);
        return $this->generateFromPayload($payload, 'fr');
    }
 
    private function renderPdf(string $html): string
    {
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

