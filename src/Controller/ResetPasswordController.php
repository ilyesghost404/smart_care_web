<?php

namespace App\Controller;

use App\Repository\UsersRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

class ResetPasswordController extends AbstractController
{
    #[Route('/forgot-password', name: 'app_forgot_password')]
    public function forgotPassword(Request $request, UsersRepository $usersRepository, MailerInterface $mailer): Response
    {
        if ($request->isMethod('POST')) {
            $email = $request->request->get('email');
            $user = $usersRepository->findOneBy(['email' => $email]);

            if ($user) {
                // Generate a 6-digit code
                $code = sprintf('%06d', random_int(100000, 999999));
                
                // Save code and email to session
                $session = $request->getSession();
                $session->set('reset_password_code', $code);
                $session->set('reset_password_email', $email);

                // Send email
                $emailMessage = (new TemplatedEmail())
                    ->from(new Address('oussemahmida99@gmail.com', 'SmartCare'))
                    ->to($user->getEmail())
                    ->subject('Votre code de réinitialisation de mot de passe')
                    ->htmlTemplate('security/emails/reset_password.html.twig')
                    ->context([
                        'user' => $user,
                        'resetToken' => $code, // reusing generic name
                    ]);

                $mailer->send($emailMessage);
            }

            // Even if user not found, we redirect to verify to prevent user enumeration
            if (!$user) {
                // For security, you might want to simulate a delay or set a dummy session, 
                // but setting the email in session is required to proceed to the verify page
                $session = $request->getSession();
                $session->set('reset_password_email', $email);
                // We won't set a code so it will never verify, or we can set a random code
                $session->set('reset_password_code', 'INVALID_DUMMY_CODE_NEVER_MATCH');
            }

            return $this->redirectToRoute('app_verify_reset_code');
        }

        return $this->render('security/forgot_password.html.twig');
    }

    #[Route('/verify-code', name: 'app_verify_reset_code')]
    public function verifyCode(Request $request): Response
    {
        $session = $request->getSession();
        $email = $session->get('reset_password_email');

        if (!$email) {
            return $this->redirectToRoute('app_forgot_password');
        }

        $error = null;

        if ($request->isMethod('POST')) {
            $code = $request->request->get('code');
            $sessionCode = $session->get('reset_password_code');

            if ($code === $sessionCode) {
                $session->set('reset_password_verified', true);
                return $this->redirectToRoute('app_reset_password');
            }

            $error = 'Le code de vérification est incorrect.';
        }

        return $this->render('security/verify_reset_code.html.twig', [
            'email' => $email,
            'error' => $error,
        ]);
    }

    #[Route('/reset-password', name: 'app_reset_password')]
    public function resetPassword(
        Request $request, 
        UsersRepository $usersRepository, 
        UserPasswordHasherInterface $passwordHasher, 
        EntityManagerInterface $entityManager
    ): Response
    {
        $session = $request->getSession();
        
        if (!$session->get('reset_password_verified') || !$session->get('reset_password_email')) {
            return $this->redirectToRoute('app_forgot_password');
        }

        $error = null;

        if ($request->isMethod('POST')) {
            $password = $request->request->get('password');
            $confirmPassword = $request->request->get('confirm_password');

            if ($password !== $confirmPassword) {
                $error = 'Les mots de passe ne correspondent pas.';
            } elseif (strlen($password) < 6) {
                $error = 'Le mot de passe doit contenir au moins 6 caractères.';
            } else {
                $email = $session->get('reset_password_email');
                $user = $usersRepository->findOneBy(['email' => $email]);

                if ($user) {
                    $hashedPassword = $passwordHasher->hashPassword($user, $password);
                    $user->setPasswordHash($hashedPassword);
                    
                    $entityManager->flush();

                    // Clean up session
                    $session->remove('reset_password_code');
                    $session->remove('reset_password_email');
                    $session->remove('reset_password_verified');

                    $this->addFlash('success', 'Votre mot de passe a été réinitialisé avec succès. Vous pouvez maintenant vous connecter.');
                    return $this->redirectToRoute('app_login');
                } else {
                    $error = 'Utilisateur introuvable.';
                }
            }
        }

        return $this->render('security/reset_password.html.twig', [
            'error' => $error,
        ]);
    }
}
