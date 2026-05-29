<?php

namespace App\Controller;

use App\Entity\Document;
use App\Entity\HealthJournal;
use App\Entity\MedicalRecord;

use App\Entity\PatientRecord;
use App\Entity\Prescription;
use App\Entity\User;
use App\Form\DocumentType;
use App\Form\HealthJournalType;
use App\Form\MedicalRecordType;
use App\Form\PrescriptionType;
use App\Repository\DocumentRepository;
use App\Repository\HealthJournalRepository;
use App\Repository\MedicalRecordRepository;
use App\Repository\PrescriptionRepository;
use App\Service\DoctorPatientBundlePdfGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\InvalidCsrfTokenException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Service\EmergencyProfilePdfGenerator;
use Symfony\Component\String\Slugger\SluggerInterface;

#[Route('/patient-care')]
class PatientCareController extends AbstractController
{
    /**
     * Patient's Personal Health Hub
     */
    #[Route('/my-health', name: 'patient_care_my_health', methods: ['GET'])]
    #[IsGranted('ROLE_PATIENT')]
    public function myHealth(
        MedicalRecordRepository $recordRepo,
        PrescriptionRepository $prescRepo,
        HealthJournalRepository $journalRepo,
        DocumentRepository $docRepo
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        $patientRecord = $user->getPatientRecord();

        return $this->render('patient_care/my_health.html.twig', [
            'records' => $recordRepo->findBy(['patient' => $user], ['createdAt' => 'DESC']),
            'prescriptions' => $prescRepo->findBy(['patient' => $user], ['issuedAt' => 'DESC']),
            'journals' => $journalRepo->findBy(['patient' => $user], ['entryDate' => 'DESC']),
            'documents' => $docRepo->findBy(['patient' => $user], ['createdAt' => 'DESC']),
        ]);
    }

    /**
     * Patient downloads their own complete medical file as PDF (FR / EN / AR)
     */
    #[Route('/my-health/pdf/{lang}', name: 'patient_care_my_health_pdf', methods: ['GET'], requirements: ['lang' => 'fr|en|ar'])]
    #[IsGranted('ROLE_PATIENT')]
    public function myHealthPdf(
        string $lang = 'fr',
        MedicalRecordRepository $recordRepo,
        PrescriptionRepository $prescRepo,
        DocumentRepository $docRepo,
        DoctorPatientBundlePdfGenerator $pdfGenerator
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        $records       = $recordRepo->findBy(['patient' => $user], ['createdAt' => 'DESC']);
        $prescriptions = $prescRepo->findBy(['patient' => $user], ['issuedAt' => 'DESC']);
        $documents     = $docRepo->findBy(['patient' => $user], ['createdAt' => 'DESC']);

        // Build payload inline: derive the attending doctor's name from the most recent record if available
        $doctorName = !empty($records) ? $records[0]->getDoctor()->getFullName() : '-';

        $payload = [
            'patient_name' => $user->getFullName(),
            'doctor_name'  => $doctorName,
            'generated_at' => (new \DateTime())->format(\DateTimeInterface::ATOM),
            'records' => array_map(fn(MedicalRecord $r) => [
                'created_at' => $r->getCreatedAt()?->format('d/m/Y H:i') ?? '-',
                'diagnosis'  => $r->getDiagnosis() ?? '-',
                'notes'      => $r->getNotes() ?? '-',
            ], $records),
            'prescriptions' => array_map(fn(Prescription $p) => [
                'issued_at'    => $p->getIssuedAt()?->format('d/m/Y') ?? '-',
                'medication'   => $p->getMedication() ?? '-',
                'dosage'       => $p->getDosage() ?? '-',
                'instructions' => $p->getInstructions() ?? '-',
            ], $prescriptions),
            'documents' => array_map(fn(Document $d) => [
                'created_at' => $d->getCreatedAt()?->format('d/m/Y H:i') ?? '-',
                'file_name'  => $d->getFileName() ?? '-',
                'mime_type'  => $d->getMimeType() ?? '-',
                'status'     => $d->getStatus() ?? '-',
            ], $documents),
        ];

        $pdfContent = $pdfGenerator->generateFromPayload($payload, $lang);

        $filename = sprintf(
            'dossier-medical-%s-%s-%s.pdf',
            strtolower(str_replace(' ', '-', $user->getFullName())),
            $lang,
            date('Y-m-d')
        );

        return new Response($pdfContent, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * Patient sends GPS location as an emergency alert
     */
    #[Route('/send-location', name: 'patient_care_send_location', methods: ['POST'])]
    #[IsGranted('ROLE_PATIENT')]
    public function sendLocation(
        Request $request, 
        CsrfTokenManagerInterface $csrfTokenManager,
        EntityManagerInterface $em,
        \App\Repository\NotificationRepository $notifyRepo
    ): JsonResponse {
        $data = json_decode($request->getContent(), true);
        if (!$data) {
            return $this->json(['success' => false, 'message' => 'Invalid request'], 400);
        }

        $token = new CsrfToken('send_location', $data['_token'] ?? '');
        if (!$csrfTokenManager->isTokenValid($token)) {
            return $this->json(['success' => false, 'message' => 'Invalid CSRF token.'], 403);
        }

        /** @var User $user */
        $user = $this->getUser();
        $patientName = $user->getFullName();

        // 1. Anti-Spam Mechanism (max 3 alerts per 60 sec per patientName)
        $recentAlertCount = $notifyRepo->countEmergencyAlertsInLastMinute($patientName);
        if ($recentAlertCount >= 3) {
            return $this->json([
                'success' => false, 
                'message' => 'Limite atteinte. Veuillez attendre 60 secondes avant de renvoyer une alerte.'
            ], 429);
        }

        // 2. Automatically Delete Alerts older than 24h
        $notifyRepo->cleanOldEmergencyAlerts();

        $lat = (float) ($data['latitude']  ?? 0);
        $lng = (float) ($data['longitude'] ?? 0);
        $mapsUrl = sprintf('https://maps.google.com/?q=%s,%s', $lat, $lng);

        $patientRecord = $user->getPatientRecord();
        if (!$patientRecord) {
            return $this->json(['success' => false, 'message' => 'No profile linked.'], 400);
        }

        // 3. Dispatch notification to all assigned doctors
        $doctors = $patientRecord->getDoctors();
        $notified = 0;

        foreach ($doctors as $doctorProfile) {
            $doctorUser = $doctorProfile->getUser();
            if ($doctorUser) {
                $notification = new \App\Entity\Notification();
                $notification->setUser($doctorUser);
                $notification->setTitle('🚨 Alerte urgence patient');
                $notification->setContent(sprintf(
                    'Le patient %s a partagé sa localisation d’urgence. Position: %.6f, %.6f.',
                    $patientName,
                    $lat,
                    $lng
                ));
                $notification->setActionUrl($mapsUrl);
                $em->persist($notification);
                $notified++;
            }
        }

        $em->flush();

        return $this->json([
            'success'  => true,
            'message' => 'Alerte transmise à vos médecins.',
            'maps_url' => $mapsUrl,
            'notified' => $notified,
        ]);
    }

    /**
     * Doctor's view of a specific patient's medical file
     * This route resolves by PatientRecord ID (primary clinical anchor)
     */
    #[Route('/medical-file/{patientRecord}', name: 'patient_care_medical_file', methods: ['GET'])]
    #[IsGranted('ROLE_DOCTOR')]
    public function medicalFile(
        PatientRecord $patientRecord,
        MedicalRecordRepository $recordRepo,
        PrescriptionRepository $prescRepo,
        HealthJournalRepository $journalRepo,
        DocumentRepository $docRepo
    ): Response {
        $patientUser = $patientRecord->getUser();

        return $this->render('patient_care/medical_file.html.twig', [
            'patient' => $patientUser,
            'patientRecord' => $patientRecord,
            'records' => $recordRepo->findBy(['patient' => $patientUser], ['createdAt' => 'DESC']),
            'prescriptions' => $prescRepo->findBy(['patient' => $patientUser], ['issuedAt' => 'DESC']),
            'journals' => $journalRepo->findBy(['patient' => $patientUser], ['entryDate' => 'DESC']),
            'documents' => $docRepo->findBy(['patient' => $patientUser], ['createdAt' => 'DESC']),
        ]);
    }

    /**
     * Generate a full PDF bundle of a patient's medical file (doctor only)
     */
    #[Route('/medical-file/{patientRecord}/pdf/{lang}', name: 'patient_care_medical_file_pdf', methods: ['GET'], requirements: ['lang' => 'fr|en|ar'])]
    #[IsGranted('ROLE_DOCTOR')]
    public function medicalFilePdf(
        PatientRecord $patientRecord,
        string $lang = 'fr',
        MedicalRecordRepository $recordRepo,
        PrescriptionRepository $prescRepo,
        DocumentRepository $docRepo,
        DoctorPatientBundlePdfGenerator $pdfGenerator
    ): Response {
        /** @var User $doctor */
        $doctor = $this->getUser();
        $patientUser = $patientRecord->getUser();

        $records       = $recordRepo->findBy(['patient' => $patientUser], ['createdAt' => 'DESC']);
        $prescriptions = $prescRepo->findBy(['patient' => $patientUser], ['issuedAt' => 'DESC']);
        $documents     = $docRepo->findBy(['patient' => $patientUser], ['createdAt' => 'DESC']);

        $payload = $pdfGenerator->buildPayload($patientUser, $doctor, $records, $prescriptions, $documents);
        $pdfContent = $pdfGenerator->generateFromPayload($payload, $lang);

        $filename = sprintf(
            'dossier-medical-%s-%s-%s.pdf',
            strtolower(str_replace(' ', '-', $patientUser->getFullName())),
            $lang,
            date('Y-m-d')
        );

        return new Response($pdfContent, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    #[Route('/add-record/{patientRecord}', name: 'patient_care_add_record', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_DOCTOR')]
    public function addRecord(PatientRecord $patientRecord, Request $request, EntityManagerInterface $em): Response
    {
        $patientUser = $patientRecord->getUser();
        $record = new MedicalRecord();
        $record->setPatient($patientUser);
        $record->setDoctor($this->getUser());

        $form = $this->createForm(MedicalRecordType::class, $record);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($record);
            $em->flush();

            $this->addFlash('success', 'Medical record added successfully.');
            return $this->redirectToRoute('patient_care_medical_file', ['patientRecord' => $patientRecord->getId()]);
        }

        return $this->render('patient_care/add_record.html.twig', [
            'form' => $form->createView(),
            'patient' => $patientUser,
            'patientRecord' => $patientRecord,
        ]);
    }

    #[Route('/add-prescription/{patientRecord}', name: 'patient_care_add_prescription', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_DOCTOR')]
    public function addPrescription(
        PatientRecord $patientRecord, 
        Request $request, 
        EntityManagerInterface $em,
        MedicalRecordRepository $recordRepo
    ): Response {
        $patientUser = $patientRecord->getUser();
        $prescription = new Prescription();
        $prescription->setPatient($patientUser);
        $prescription->setDoctor($this->getUser());

        $recordId = $request->query->get('record_id');
        if ($recordId) {
            $record = $recordRepo->find($recordId);
            if ($record && $record->getPatient() === $patientUser) {
                $prescription->setMedicalRecord($record);
            }
        }

        $form = $this->createForm(PrescriptionType::class, $prescription);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($prescription);
            $em->flush();

            $this->addFlash('success', 'Prescription issued successfully.');
            return $this->redirectToRoute('patient_care_medical_file', ['patientRecord' => $patientRecord->getId()]);
        }

        return $this->render('patient_care/add_prescription.html.twig', [
            'form' => $form->createView(),
            'patient' => $patientUser,
            'patientRecord' => $patientRecord,
            'record' => $prescription->getMedicalRecord(),
        ]);
    }

    #[Route('/add-journal', name: 'patient_care_add_journal', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_PATIENT')]
    public function addJournal(Request $request, EntityManagerInterface $em, HealthJournalRepository $journalRepo): Response
    {
        $journal = new HealthJournal();
        $user = $this->getUser();
        $journal->setPatient($user);

        $form = $this->createForm(HealthJournalType::class, $journal);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($journal);
            $em->flush();

            $this->addFlash('success', 'Journal entry saved.');
            return $this->redirectToRoute('patient_care_add_journal');
        }

        $journals = $journalRepo->findBy(['patient' => $user], ['entryDate' => 'DESC']);

        return $this->render('patient_care/add_journal.html.twig', [
            'form' => $form->createView(),
            'journals' => $journals,
        ]);
    }

    #[Route('/upload-document/{patientRecord}', name: 'patient_care_upload_document', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function uploadDocument(
        PatientRecord $patientRecord, 
        Request $request, 
        EntityManagerInterface $em, 
        SluggerInterface $slugger
    ): Response {
        $patientUser = $patientRecord->getUser();
        $document = new Document();
        $document->setPatient($patientUser);
        $document->setUploadedBy($this->getUser());

        $form = $this->createForm(DocumentType::class, $document);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $file = $form->get('file')->getData();

            if ($file) {
                $originalFilename = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                $safeFilename = $slugger->slug($originalFilename);
                $newFilename = $safeFilename.'-'.uniqid().'.'.$file->guessExtension();

                $document->setFileName($file->getClientOriginalName());
                $document->setMimeType($file->getClientMimeType());

                try {
                    $file->move(
                        $this->getParameter('patient_documents_directory'),
                        $newFilename
                    );
                    $document->setFilePath($newFilename);
                } catch (FileException $e) {
                    $this->addFlash('error', 'Could not upload file.');
                }
            }

            $em->persist($document);
            $em->flush();

            $this->addFlash('success', 'Document uploaded.');
            
            if ($this->isGranted('ROLE_DOCTOR')) {
                return $this->redirectToRoute('patient_care_medical_file', ['patientRecord' => $patientRecord->getId()]);
            }
            return $this->redirectToRoute('patient_care_my_health');
        }

        return $this->render('patient_care/upload_document.html.twig', [
            'form' => $form->createView(),
            'patient' => $patientUser,
            'patientRecord' => $patientRecord,

        ]);
    }

    #[Route('/generate-emergency-profile', name: 'patient_care_generate_emergency_profile', methods: ['POST'])]
    #[IsGranted('ROLE_PATIENT')]
    public function generateEmergencyProfile(
        Request $request,
        PrescriptionRepository $prescRepo,
        EmergencyProfilePdfGenerator $pdfGenerator
    ): Response {
        if (!$this->isCsrfTokenValid('generate_emergency_profile', $request->request->get('_token'))) {
            $this->addFlash('error', 'Token de sécurité invalide.');
            return $this->redirectToRoute('patient_care_my_health');
        }

        /** @var User $user */
        $user = $this->getUser();
        $prescriptions = $prescRepo->findBy(['patient' => $user], ['issuedAt' => 'DESC']);

        $pdfContent = $pdfGenerator->generate($user, $prescriptions);

        return new Response($pdfContent, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="profil-urgence-' . date('Y-m-d') . '.pdf"',
        ]);
    }

}
