<?php

namespace App\Controller;

use App\Entity\DoctorProfile;
use App\Form\DoctorProfileType;
use App\Repository\DoctorProfileRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/doctor-profiles')]
class DoctorProfilesController extends AbstractController
{
    #[Route('/', name: 'doctor_profiles_index', methods: ['GET'])]
    public function index(DoctorProfileRepository $doctorProfileRepository): Response
    {
        return $this->render('doctor_profiles/index.html.twig', [
            'doctors' => $doctorProfileRepository->findAllWithUser(),
        ]);
    }

    #[Route('/new', name: 'doctor_profiles_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $doctorProfile = new DoctorProfile();
        $form = $this->createForm(DoctorProfileType::class, $doctorProfile, ['is_edit' => false]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($doctorProfile);
            $entityManager->flush();

            $this->addFlash('success', 'Doctor Profile created successfully.');
            return $this->redirectToRoute('doctor_profiles_index');
        }

        return $this->render('doctor_profiles/new.html.twig', [
            'doctor' => $doctorProfile,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}/edit', name: 'doctor_profiles_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, DoctorProfile $doctorProfile, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(DoctorProfileType::class, $doctorProfile, ['is_edit' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            $this->addFlash('success', 'Doctor Profile updated successfully.');
            return $this->redirectToRoute('doctor_profiles_index');
        }

        return $this->render('doctor_profiles/edit.html.twig', [
            'doctor' => $doctorProfile,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}/delete', name: 'doctor_profiles_delete', methods: ['GET', 'POST'])]
    public function delete(Request $request, DoctorProfile $doctorProfile, EntityManagerInterface $entityManager): Response
    {
        $entityManager->remove($doctorProfile);
        $entityManager->flush();
        $this->addFlash('success', 'Doctor Profile deleted successfully.');

        return $this->redirectToRoute('doctor_profiles_index');
    }
}
