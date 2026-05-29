<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\ReceptionistType;
use App\Repository\UsersRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/receptionists')]
class ReceptionistsController extends AbstractController
{
    #[Route('/', name: 'receptionists_index', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function index(Request $request, UsersRepository $usersRepository): Response
    {
        $page = $request->query->getInt('page', 1);
        $limit = 10;
        $query = $request->query->get('q');

        $receptionists = $usersRepository->findPaginatedFiltered('ROLE_RECEPTIONIST', $query, $page, $limit);
        $totalItems = $usersRepository->countFiltered('ROLE_RECEPTIONIST', $query);
        $maxPages = (int) ceil($totalItems / $limit);

        return $this->render('receptionists/index.html.twig', [
            'receptionists' => $receptionists,
            'query' => $query,
            'currentPage' => $page,
            'maxPages' => $maxPages
        ]);
    }

    #[Route('/new', name: 'receptionists_new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function new(Request $request, EntityManagerInterface $entityManager, UserPasswordHasherInterface $passwordHasher): Response
    {
        $receptionist = new User();
        $receptionist->setRoles(['ROLE_RECEPTIONIST']);
        $receptionist->setActive(true);

        $form = $this->createForm(ReceptionistType::class, $receptionist, ['require_password' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $plainPassword = $form->get('plainPassword')->getData();
            if ($plainPassword) {
                $receptionist->setPasswordHash($passwordHasher->hashPassword($receptionist, $plainPassword));
            }

            $entityManager->persist($receptionist);
            $entityManager->flush();

            $this->addFlash('success', 'Réceptionniste créé(e) avec succès.');
            return $this->redirectToRoute('receptionists_index');
        }

        return $this->render('receptionists/new.html.twig', [
            'receptionist' => $receptionist,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}/edit', name: 'receptionists_edit', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function edit(Request $request, User $receptionist, EntityManagerInterface $entityManager, UserPasswordHasherInterface $passwordHasher): Response
    {
        if (!in_array('ROLE_RECEPTIONIST', $receptionist->getRoles())) {
            $this->addFlash('danger', 'Utilisateur invalide.');
            return $this->redirectToRoute('receptionists_index');
        }

        $form = $this->createForm(ReceptionistType::class, $receptionist, ['require_password' => false]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($form->has('plainPassword')) {
                $plainPassword = $form->get('plainPassword')->getData();
                if ($plainPassword) {
                    $receptionist->setPasswordHash($passwordHasher->hashPassword($receptionist, $plainPassword));
                }
            }

            $entityManager->flush();

            $this->addFlash('success', 'Réceptionniste mis(e) à jour.');
            return $this->redirectToRoute('receptionists_index');
        }

        return $this->render('receptionists/edit.html.twig', [
            'receptionist' => $receptionist,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}/delete', name: 'receptionists_delete', methods: ['POST', 'GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(Request $request, User $receptionist, EntityManagerInterface $entityManager): Response
    {
        if (in_array('ROLE_RECEPTIONIST', $receptionist->getRoles())) {
            $entityManager->remove($receptionist);
            $entityManager->flush();
            $this->addFlash('success', 'Réceptionniste supprimé(e).');
        }

        return $this->redirectToRoute('receptionists_index');
    }

    #[Route('/management/patients-doctors', name: 'receptionists_patients_doctors', methods: ['GET'])]
    #[IsGranted('ROLE_RECEPTIONIST')]
    public function patientsDoctors(Request $request, \App\Repository\PatientRecordRepository $patientRepo, \App\Repository\DoctorProfileRepository $doctorRepo): Response
    {
        $q = $request->query->get('q', '');
        $page = $request->query->getInt('page', 1);
        $limit = 10;

        // Basic manual filtering/paginating implementation 
        $allPatients = $patientRepo->findAll();
        if (!empty($q)) {
            $allPatients = array_filter($allPatients, fn($p) => stripos($p->getUser()->getFullName(), $q) !== false);
        }
        
        $paginatedPatients = array_slice($allPatients, ($page - 1) * $limit, $limit);
        $maxPages = (int) ceil(count($allPatients) / $limit);

        return $this->render('receptionists/patients_doctors_index.html.twig', [
            'patients' => $paginatedPatients,
            'doctors' => $doctorRepo->findAll(),
            'query' => $q,
            'currentPage' => $page,
            'maxPages' => $maxPages ?: 1,
        ]);
    }

    #[Route('/management/assign-patient', name: 'receptionists_assign_patient', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_RECEPTIONIST')]
    public function assignPatient(Request $request, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(\App\Form\PatientAssignmentType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $patientUser = $data['patient']; // Expects User object per form type
            $doctorProfile = $data['doctor'];

            $patientRecord = $patientUser->getPatientRecord();
            
            if (!$patientRecord) {
                // Auto-create basic record if missing somehow
                $patientRecord = new \App\Entity\PatientRecord();
                $patientRecord->setUser($patientUser);
                $entityManager->persist($patientRecord);
            }

            // Make association
            $doctorProfile->addPatient($patientRecord);
            $entityManager->flush();

            $this->addFlash('success', sprintf('Le patient %s a bien été assigné au Dr. %s.', $patientUser->getFullName(), $doctorProfile->getUser()->getFullName()));
            return $this->redirectToRoute('receptionists_patients_doctors');
        }

        return $this->render('receptionists/assign_patient.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/api/recommend-doctors/{userId}', name: 'api_recommend_doctors', methods: ['GET'])]
    #[IsGranted('ROLE_RECEPTIONIST')]
    public function getRecommendations(string $userId, \App\Repository\UsersRepository $usersRepo, \App\Repository\AppointmentRepository $apptRepo, \App\Repository\DoctorProfileRepository $doctorRepo, \App\Repository\ServiceRepository $serviceRepo): Response
    {
        // Resolve patient user
        $user = $usersRepo->find($userId);
        if (!$user) {
            return $this->json(['error' => 'Patient introuvable.'], 404);
        }

        /** @var \App\Entity\User $receptionist */
        $receptionist = $this->getUser();
        $receptionistServiceId = $receptionist->getServiceId();

        // --- Pre-filter: doctors in the receptionist's service (if assigned) ---
        $allDoctors = $doctorRepo->findAll();

        if ($receptionistServiceId) {
            $serviceDoctors = array_filter($allDoctors, function (\App\Entity\DoctorProfile $doc) use ($receptionistServiceId) {
                foreach ($doc->getServices() as $svc) {
                    if ($svc->getId() === $receptionistServiceId) {
                        return true;
                    }
                }
                return false;
            });
            // Fallback to all doctors if none match (e.g. service has no assigned doctors yet)
            $poolDoctors = !empty($serviceDoctors) ? $serviceDoctors : $allDoctors;
            $serviceLabel = null;
            $service = $serviceRepo->find($receptionistServiceId);
            if ($service) {
                $serviceLabel = $service->getName();
            }
        } else {
            $poolDoctors = $allDoctors;
            $serviceLabel = null;
        }

        $poolDoctorIds = array_map(fn($d) => (string) $d->getId(), $poolDoctors);

        // --- 1. History: past doctors who are also in the service pool ---
        $pastAppointments = $apptRepo->findBy(['patient' => $user]);
        $knownDoctorMap = [];
        foreach ($pastAppointments as $appt) {
            $doc = $appt->getDoctor();
            if ($doc && $doc->getDoctorProfile()) {
                $profId = (string) $doc->getDoctorProfile()->getId();
                // Only recommend if the doctor belongs to receptionist's service pool
                if (!isset($knownDoctorMap[$profId]) && in_array($profId, $poolDoctorIds, true)) {
                    $reason = 'Historique : déjà consulté ce praticien';
                    if ($serviceLabel) {
                        $reason .= ' · Service ' . $serviceLabel;
                    }
                    $knownDoctorMap[$profId] = [
                        'id'     => $profId,
                        'name'   => $doc->getFullName(),
                        'spec'   => $doc->getDoctorProfile()->getSpecialization(),
                        'reason' => $reason,
                        'type'   => 'history',
                    ];
                }
            }
        }

        // --- 2. Workload balancing within the service pool ---
        $poolArray = array_values($poolDoctors);
        usort($poolArray, fn($a, $b) => count($a->getPatients()) <=> count($b->getPatients()));

        $availableDoctors = [];
        foreach (array_slice($poolArray, 0, 5) as $doc) {
            $patCount = count($doc->getPatients());
            $reason = 'Charge faible : ' . $patCount . ' patient' . ($patCount !== 1 ? 's' : '') . ' actuellement';
            if ($serviceLabel) {
                $reason .= ' · Service ' . $serviceLabel;
            }
            $availableDoctors[] = [
                'id'     => (string) $doc->getId(),
                'name'   => $doc->getUser()->getFullName(),
                'spec'   => $doc->getSpecialization(),
                'reason' => $reason,
                'type'   => 'workload',
            ];
        }

        return $this->json([
            'history'      => array_values($knownDoctorMap),
            'available'    => $availableDoctors,
            'service'      => $serviceLabel,
            'serviceScoped' => $receptionistServiceId !== null,
        ]);
    }
}
