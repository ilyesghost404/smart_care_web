<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\UserType;
use App\Repository\UsersRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/users')]
class UsersController extends AbstractController
{
    #[Route('/', name: 'users_index', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function index(Request $request, UsersRepository $userRepository): Response
    {
        $page = $request->query->getInt('page', 1);
        $limit = 10;
        $query = $request->query->get('q');

        $users = $userRepository->findPaginatedFiltered(null, $query, $page, $limit);
        $totalItems = $userRepository->countFiltered(null, $query);
        $maxPages = (int) ceil($totalItems / $limit);

        return $this->render('users/index.html.twig', [
            'users' => $users,
            'query' => $query,
            'currentPage' => $page,
            'maxPages' => $maxPages
        ]);
    }

    #[Route('/patients', name: 'admin_patients_index', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function patientsIndex(UsersRepository $userRepository): Response
    {
        return $this->render('users/patients.html.twig', [
            'users' => $userRepository->findByRole('ROLE_PATIENT'),
        ]);
    }

    #[Route('/new', name: 'users_new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function new(Request $request, EntityManagerInterface $entityManager, UserPasswordHasherInterface $passwordHasher): Response
    {
        $user = new User();
        $form = $this->createForm(UserType::class, $user, ['require_password' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Hash the password
            $plainPassword = $form->get('plainPassword')->getData();
            if ($plainPassword) {
                $user->setPasswordHash($passwordHasher->hashPassword($user, $plainPassword));
            }

            // Manually bind selected service UUID to the flat database field
            $selectedService = $form->get('serviceSelection')->getData();
            if ($selectedService instanceof \App\Entity\Service) {
                $user->setServiceId($selectedService->getId());
            } else {
                $user->setServiceId(null);
            }

            $entityManager->persist($user);
            $entityManager->flush();

            $this->addFlash('success', 'User created successfully.');
            return $this->redirectToRoute('users_index');
        }

        return $this->render('users/new.html.twig', [
            'user' => $user,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}/edit', name: 'users_edit', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function edit(Request $request, User $user, EntityManagerInterface $entityManager, UserPasswordHasherInterface $passwordHasher): Response
    {
        if ($this->getUser() !== $user && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException('Only administrators can edit other users.');
        }

        $form = $this->createForm(UserType::class, $user, ['require_password' => false]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if (!$this->isGranted('ROLE_ADMIN')) {
                $this->addFlash('error', 'Seul un administrateur peut modifier un profil.');
                return $this->redirectToRoute('users_edit', ['id' => $user->getId()]);
            }

            // Update the linked service UUID
            $selectedService = $form->get('serviceSelection')->getData();
            if ($selectedService instanceof \App\Entity\Service) {
                $user->setServiceId($selectedService->getId());
            } else {
                $user->setServiceId(null);
            }

            $entityManager->flush();

            $this->addFlash('success', 'User updated successfully.');
            return $this->redirectToRoute('users_edit', ['id' => $user->getId()]);
        }

        return $this->render('users/edit.html.twig', [
            'user' => $user,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}/delete', name: 'users_delete', methods: ['POST', 'GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(Request $request, User $user, EntityManagerInterface $entityManager): Response
    {
        // Simple GET based delete for now since templates are not updated with form POST for delete
        // In real app, make sure to use form POST with CSRF
        $entityManager->remove($user);
        $entityManager->flush();
        $this->addFlash('success', 'User deleted successfully.');

        return $this->redirectToRoute('users_index');
    }
}
