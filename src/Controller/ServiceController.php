<?php

namespace App\Controller;

use App\Entity\Service;
use App\Form\AssignServiceToDoctorType;
use App\Form\ServiceType;
use App\Repository\DoctorProfileRepository;
use App\Repository\ServiceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/services')]
class ServiceController extends AbstractController
{
    #[Route('/', name: 'services_index', methods: ['GET'])]
    public function index(ServiceRepository $serviceRepository): Response
    {
        $user = $this->getUser();
        if (!$user) {
            return $this->redirectToRoute('app_login');
        }

        if ($this->isGranted('ROLE_ADMIN')) {
            $services = $serviceRepository->findAll();
            return $this->render('services/index.html.twig', [
                'services' => $services,
                'is_admin' => true,
            ]);
        } elseif ($this->isGranted('ROLE_DOCTOR')) {
            $doctorProfile = $user->getDoctorProfile();
            $services = $doctorProfile ? $doctorProfile->getServices() : [];
            return $this->render('services/index.html.twig', [
                'services' => $services,
                'is_admin' => false,
            ]);
        }

        throw $this->createAccessDeniedException('You do not have permission to view services.');
    }

    #[Route('/new', name: 'services_new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $service = new Service();
        $form = $this->createForm(ServiceType::class, $service);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $service->setCreatedBy($this->getUser());
            $entityManager->persist($service);
            $entityManager->flush();

            $this->addFlash('success', 'Service created successfully.');
            return $this->redirectToRoute('services_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('services/new.html.twig', [
            'service' => $service,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}/edit', name: 'services_edit', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function edit(Request $request, Service $service, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(ServiceType::class, $service);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            $this->addFlash('success', 'Service updated successfully.');
            return $this->redirectToRoute('services_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('services/edit.html.twig', [
            'service' => $service,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}', name: 'services_delete', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(Request $request, Service $service, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete' . $service->getId(), $request->request->get('_token'))) {
            $entityManager->remove($service);
            $entityManager->flush();
            $this->addFlash('success', 'Service deleted successfully.');
        }

        return $this->redirectToRoute('services_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/assign', name: 'services_assign', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function assign(Request $request, Service $service, DoctorProfileRepository $doctorRepo, EntityManagerInterface $entityManager): Response
    {
        // Find all doctors currently assigned to this service
        $currentDoctors = $doctorRepo->createQueryBuilder('d')
            ->join('d.services', 's')
            ->where('s.id = :serviceId')
            ->setParameter('serviceId', $service->getId())
            ->getQuery()
            ->getResult();

        $form = $this->createForm(AssignServiceToDoctorType::class, ['doctors' => $currentDoctors]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $selectedDoctors = $form->get('doctors')->getData();

            // 1. Remove service from doctors who were unselected
            foreach ($currentDoctors as $doctor) {
                if (!in_array($doctor, $selectedDoctors, true)) {
                    $doctor->removeService($service);
                }
            }

            // 2. Add service to newly selected doctors
            foreach ($selectedDoctors as $doctor) {
                if (!in_array($doctor, $currentDoctors, true)) {
                    $doctor->addService($service);
                }
            }

            $entityManager->flush();

            $this->addFlash('success', 'Doctors assigned to service successfully.');
            return $this->redirectToRoute('services_index');
        }

        return $this->render('services/assign.html.twig', [
            'service' => $service,
            'form' => $form->createView(),
        ]);
    }
}
