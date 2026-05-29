<?php

namespace App\Controller;

use App\Entity\PatientRecord;
use App\Form\PatientRecordType;
use App\Repository\PatientRecordRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Repository\DoctorProfileRepository;

#[Route('/patient-records')]
class PatientRecordController extends AbstractController
{
    #[Route('/', name: 'patients_index', methods: ['GET'])]
    public function index(
        Request $request, 
        PatientRecordRepository $patientRecordRepository,
        \App\Repository\NotificationRepository $notifyRepo
    ): Response {
        $page = $request->query->getInt('page', 1);
        $limit = 10;
        $query = $request->query->get('q');

        $activeAlerts = [];

        if ($this->isGranted('ROLE_STAFF')) { // Admins and Receptionists
            $patients = $patientRecordRepository->findPaginatedFiltered($query, $page, $limit);
            $totalItems = $patientRecordRepository->countFiltered($query);
        } elseif ($this->isGranted('ROLE_DOCTOR')) { // Doctors see only their patients
            /** @var \App\Entity\User $user */
            $user = $this->getUser();
            
            // Load active emergency alerts to display directly in the list
            $activeAlerts = $notifyRepo->findActiveAlertsForUser($user);

            // For doctors, we leverage findByDoctor and simple pagination on that result
            // If dynamic finder fails, we fall back safely to the user's collection.
            try {
                $allPatients = $patientRecordRepository->findByDoctor($user);
            } catch (\Exception $e) {
                $profile = $user->getDoctorProfile();
                $allPatients = $profile ? $profile->getPatients()->toArray() : [];
            }
            
            $totalItems = count($allPatients);
            $patients = array_slice($allPatients, ($page - 1) * $limit, $limit);
        } else {
            $patients = [];
            $totalItems = 0;
        }

        $maxPages = (int) ceil($totalItems / $limit);

        return $this->render('patients/index.html.twig', [
            'patients' => $patients,
            'query' => $query,
            'currentPage' => $page,
            'maxPages' => $maxPages,
            'totalItems' => $totalItems,
            'activeAlerts' => $activeAlerts,
        ]);
    }

    #[Route('/new', name: 'patients_new', methods: ['GET', 'POST'])]
    #[\Symfony\Component\Security\Http\Attribute\IsGranted('ROLE_ADMIN')]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $patientRecord = new PatientRecord();
        $form = $this->createForm(PatientRecordType::class, $patientRecord, ['is_edit' => false]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($patientRecord);
            $entityManager->flush();

            $this->addFlash('success', 'Patient Record created successfully.');
            return $this->redirectToRoute('patients_index');
        }

        return $this->render('patients/new.html.twig', [
            'patient' => $patientRecord,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}/edit', name: 'patients_edit', methods: ['GET', 'POST'])]
    #[\Symfony\Component\Security\Http\Attribute\IsGranted('ROLE_ADMIN')]
    public function edit(Request $request, PatientRecord $patientRecord, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(PatientRecordType::class, $patientRecord, ['is_edit' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            $this->addFlash('success', 'Patient Record updated successfully.');
            return $this->redirectToRoute('patients_index');
        }

        return $this->render('patients/edit.html.twig', [
            'patient' => $patientRecord,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}/delete', name: 'patients_delete', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(Request $request, PatientRecord $patientRecord, EntityManagerInterface $entityManager): Response
    {
        $entityManager->remove($patientRecord);
        $entityManager->flush();
        $this->addFlash('success', 'Patient Record deleted successfully.');

        return $this->redirectToRoute('patients_index');
    }

    #[Route('/{id}/assign-doctor', name: 'patients_assign_doctor', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_STAFF')]
    public function assignDoctor(Request $request, PatientRecord $patientRecord, EntityManagerInterface $entityManager, DoctorProfileRepository $doctorProfileRepository): Response
    {
        /** @var \App\Entity\User $user */
        $user = $this->getUser();
        $doctors = $doctorProfileRepository->findAll();

        if ($this->isGranted('ROLE_RECEPTIONIST') && $user->getServiceId()) {
            $serviceId = $user->getServiceId();
            $doctors = array_filter($doctors, function(\App\Entity\DoctorProfile $doc) use ($serviceId) {
                foreach ($doc->getServices() as $s) {
                    if ($s->getId() === $serviceId) {
                        return true;
                    }
                }
                return false;
            });
        }

        if ($request->isMethod('POST')) {
            $doctorId = $request->request->get('doctor_id');
            if ($doctorId) {
                $doctor = $doctorProfileRepository->find($doctorId);
                // Also verify doctor is valid for this receptionist if posted
                $isValidDoctor = true;
                if ($this->isGranted('ROLE_RECEPTIONIST') && $user->getServiceId()) {
                    $isValidDoctor = false;
                    foreach ($doctor->getServices() as $s) {
                        if ($s->getId() === $user->getServiceId()) {
                            $isValidDoctor = true;
                            break;
                        }
                    }
                }

                if ($doctor && $isValidDoctor) {
                    $patientRecord->addDoctor($doctor);
                    $entityManager->flush();
                    $this->addFlash('success', 'Médecin assigné avec succès.');
                    return $this->redirectToRoute('patients_index');
                } else {
                    $this->addFlash('error', 'Médecin invalide pour votre service.');
                }
            }
        }

        return $this->render('patients/assign_doctor.html.twig', [
            'patient' => $patientRecord,
            'doctors' => $doctors,
            'patientUserId' => $patientRecord->getUser()?->getId(),
        ]);
    }

}
