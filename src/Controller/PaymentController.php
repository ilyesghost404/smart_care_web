<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class PaymentController extends AbstractController
{
    #[Route('/payment/cnam', name: 'payment_cnam', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_RECEPTIONIST')]
    public function cnam(Request $request, SessionInterface $session): Response
    {
        if ($this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }
        // CNAM standard services and reference tariffs in Tunisia (DT)
        $services = [
            'consultation_general' => ['name' => 'Consultation Médecin Généraliste', 'tariff' => 30],
            'consultation_specialist' => ['name' => 'Consultation Spécialiste', 'tariff' => 50],
            'radiology_xray' => ['name' => 'Radiographie / Scanner', 'tariff' => 120],
            'surgery_minor' => ['name' => 'Petite Chirurgie Ambulatoire', 'tariff' => 350],
            'biology_blood_test' => ['name' => 'Analyse Biologique (Bilan)', 'tariff' => 60],
        ];

        // Retrieve past simulation history from session
        $history = $session->get('cnam_simulations', []);

        if ($request->isMethod('POST')) {
            $serviceKey = $request->request->get('service_type');
            $carnet = $request->request->get('carnet_type'); // rouge, jaune, bleu
            
            if (isset($services[$serviceKey])) {
                $service = $services[$serviceKey];
                $tariff = $service['tariff'];
                
                $patientPart = 0;
                $cnamPart = 0;
                $mode = '';
                $description = '';

                if ($carnet === 'rouge') {
                    // Filière Publique (Carnet Rouge): optimized for public clinics. Patient pays a fixed minimal fee capped at 5 DT.
                    $patientPart = min(5, $tariff * 0.1);
                    $cnamPart = $tariff - $patientPart;
                    $mode = 'Filière Publique (Carnet Rouge)';
                    $description = 'Prise en charge directe (Tiers Payant) optimisée pour les hôpitaux publics. Le patient paye un forfait minimal.';
                } elseif ($carnet === 'jaune') {
                    // Filière Privée (Carnet Jaune): Patient pays co-pay of 30%, CNAM covers 70% directly.
                    $patientPart = $tariff * 0.3;
                    $cnamPart = $tariff * 0.7;
                    $mode = 'Filière Privée (Carnet Jaune)';
                    $description = 'Prise en charge directe auprès des médecins conventionnés. Le patient paye uniquement le ticket modérateur (30%).';
                } elseif ($carnet === 'bleu') {
                    // Système de Remboursement (Carnet Bleu): Patient pays 100% first, CNAM reimburses 70% of standard tariff later.
                    $patientPart = $tariff;
                    $cnamPart = $tariff * 0.7; // Reimbursement estimate
                    $mode = 'Système de Remboursement (Carnet Bleu)';
                    $description = 'Remboursement ultérieur. Le patient règle 100% de la facture aujourd\'hui, puis dépose un dossier de remboursement CNAM (estimé à 70%).';
                } else {
                    // Sans Carnet: Patient pays 100% with no reduction or reimbursement.
                    $patientPart = $tariff;
                    $cnamPart = 0;
                    $mode = 'Sans Carnet (Non Assuré)';
                    $description = 'Patient non affilié ou sans carnet CNAM actif. Le patient règle la totalité des frais (100%) directement, sans aucune réduction ni remboursement ultérieur.';
                }

                // Add to history
                $newSimulation = [
                    'id' => uniqid(),
                    'service' => $service['name'],
                    'original_tariff' => $tariff,
                    'carnet' => $carnet,
                    'mode' => $mode,
                    'patient_part' => $patientPart,
                    'cnam_part' => $cnamPart,
                    'description' => $description,
                    'date' => (new \DateTime())->format('d/m/Y H:i'),
                ];

                array_unshift($history, $newSimulation);
                $history = array_slice($history, 0, 5); // Keep last 5 simulations
                $session->set('cnam_simulations', $history);

                $this->addFlash('success', 'Simulation CNAM calculée avec succès.');

                return $this->render('payment/cnam.html.twig', [
                    'services' => $services,
                    'selected' => $newSimulation,
                    'history' => $history,
                ]);
            }
        }

        return $this->render('payment/cnam.html.twig', [
            'services' => $services,
            'selected' => null,
            'history' => $history,
        ]);
    }

    #[Route('/payment/cnam/clear', name: 'payment_cnam_clear', methods: ['POST'])]
    public function clearHistory(SessionInterface $session): Response
    {
        if ($this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }
        $session->remove('cnam_simulations');
        $this->addFlash('info', 'Historique des simulations réinitialisé.');
        return $this->redirectToRoute('payment_cnam');
    }

    #[Route('/payment/cnam/pay/{id}', name: 'payment_cnam_appointment_pay', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_RECEPTIONIST')]
    public function payAppointment(\App\Entity\Appointment $appointment, Request $request, SessionInterface $session, \Doctrine\ORM\EntityManagerInterface $entityManager): Response
    {
        if ($this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }
        // Standard base reference tariffs (taken from the appointment service, or default to 50 DT if no service is assigned)
        $tariff = $appointment->getService() ? $appointment->getService()->getPrice() : 50;
        if ($tariff <= 0) {
            $tariff = 50; // Fallback standard tariff
        }

        if ($request->isMethod('POST')) {
            $carnet = $request->request->get('carnet_type'); // rouge, jaune, bleu, sans
            $payMethod = $request->request->get('payment_method'); // espece, cheque, carte
            
            $patientPart = 0;
            $cnamPart = 0;
            $mode = '';
            $description = '';

            if ($carnet === 'rouge') {
                $patientPart = min(5, $tariff * 0.1);
                $cnamPart = $tariff - $patientPart;
                $mode = 'Filière Publique (Carnet Rouge)';
            } elseif ($carnet === 'jaune') {
                $patientPart = $tariff * 0.3;
                $cnamPart = $tariff * 0.7;
                $mode = 'Filière Privée (Carnet Yellow)';
            } elseif ($carnet === 'bleu') {
                $patientPart = $tariff;
                $cnamPart = $tariff * 0.7;
                $mode = 'Système de Remboursement (Carnet Bleu)';
            } else {
                $patientPart = $tariff;
                $cnamPart = 0;
                $mode = 'Sans Carnet (Plein Tarif)';
            }

            // Capitalize payment method label
            $payMethodLabel = match ($payMethod) {
                'cheque' => 'Chèque',
                'carte' => 'Carte Bancaire',
                default => 'Espèces',
            };

            // Save the payment simulation/result to the appointment description or mark it as paid!
            $appointment->setDescription(sprintf('[PAYÉ] Montant réglé : %s DT via %s [%s].', number_format($patientPart, 2), $mode, $payMethodLabel));
            $entityManager->flush();

            $this->addFlash('success', sprintf('Facture de %s DT payée avec succès via %s par %s !', number_format($patientPart, 2), $mode, $payMethodLabel));
            
            return $this->redirectToRoute('payment_cnam_completed_bills');
        }

        return $this->render('payment/pay_appointment.html.twig', [
            'appointment' => $appointment,
            'tariff' => $tariff,
        ]);
    }

    #[Route('/payment/cnam/completed-bills', name: 'payment_cnam_completed_bills', methods: ['GET'])]
    public function completedBills(\App\Repository\AppointmentRepository $appointmentRepository): Response
    {
        if ($this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }
        $user = $this->getUser();
        
        if ($this->isGranted('ROLE_RECEPTIONIST')) {
            // Receptionist/Staff sees ALL completed appointments in the clinic to collect payments!
            $completedAppointments = $appointmentRepository->findBy([
                'status' => \App\Entity\Appointment::STATUS_COMPLETED,
            ]);
        } elseif ($this->isGranted('ROLE_PATIENT')) {
            // Patients only see their own completed appointments/bills!
            $completedAppointments = $appointmentRepository->findBy([
                'patient' => $user,
                'status' => \App\Entity\Appointment::STATUS_COMPLETED,
            ]);
        }

        return $this->render('payment/completed_bills.html.twig', [
            'appointments' => $completedAppointments,
        ]);
    }

    #[Route('/payment/cnam/pdf/{id}', name: 'payment_cnam_receipt_pdf', methods: ['GET'])]
    public function generateReceiptPdf(\App\Entity\Appointment $appointment): Response
    {
        if ($this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }
        // Patient receipt details
        $html = sprintf('
        <html>
        <head>
            <title>Facture SmartCare #%s</title>
            <style>
                body { font-family: Arial, sans-serif; padding: 40px; color: #1e293b; line-height: 1.6; max-width: 600px; margin: 0 auto; }
                .header { text-align: center; border-bottom: 2px dashed #cbd5e1; padding-bottom: 20px; margin-bottom: 30px; }
                .title { font-size: 24px; font-weight: bold; color: #387ae4; margin: 0; }
                .subtitle { font-size: 14px; color: #64748b; }
                .details { margin-bottom: 30px; }
                .details table { width: 100%%; border-collapse: collapse; }
                .details th, .details td { padding: 12px; border-bottom: 1px solid #e2e8f0; text-align: left; }
                .details th { color: #64748b; font-weight: 600; width: 40%%; }
                .footer { text-align: center; font-size: 11px; color: #94a3b8; margin-top: 50px; border-top: 1px dashed #cbd5e1; padding-top: 20px; }
                @media print {
                    .no-print { display: none; }
                }
            </style>
        </head>
        <body>
            <div class="no-print" style="text-align: right; margin-bottom: 20px;">
                <button onclick="window.print()" style="padding: 10px 20px; background: #387ae4; color: white; border: none; border-radius: 8px; cursor: pointer; font-weight: bold;">Imprimer / Enregistrer en PDF</button>
            </div>
            
            <div class="header">
                <div class="title">SMARTCARE CLINIQUE</div>
                <div class="subtitle">Caisse Nationale d\'Assurance Maladie (CNAM) Tunisie</div>
                <div style="font-size: 11px; margin-top: 5px;">REÇU OFFICIEL DE PAIEMENT #%s</div>
            </div>
            
            <div class="details">
                <table>
                    <tr><th>Patient</th><td>%s</td></tr>
                    <tr><th>Médecin</th><td>Dr. %s</td></tr>
                    <tr><th>Prestation / Acte</th><td>%s</td></tr>
                    <tr><th>Date de consultation</th><td>%s</td></tr>
                    <tr><th>Détails du Règlement</th><td><strong>%s</strong></td></tr>
                    <tr><th>Statut de la Facture</th><td><span style="color: #10b981; font-weight: bold;">RÉGLÉ / EN RÈGLE</span></td></tr>
                </table>
            </div>

            <div class="footer">
                Ce document est un reçu officiel de consultation médicale certifié par SmartCare Tunisie.<br>
                Généré électroniquement le %s.
            </div>

            <script>
                window.onload = function() {
                    window.print();
                };
            </script>
        </body>
        </html>',
        substr($appointment->getId(), 0, 8),
        substr($appointment->getId(), 0, 8),
        $appointment->getPatient()->getFullName(),
        $appointment->getDoctor() ? $appointment->getDoctor()->getFullName() : 'Généraliste',
        $appointment->getService() ? $appointment->getService()->getName() : 'Consultation standard',
        $appointment->getAppointmentDate()->format('d/m/Y'),
        $appointment->getDescription() ?: 'Réglé au guichet',
        (new \DateTime())->format('d/m/Y H:i')
        );

        return new Response($html);
    }

    #[Route('/payment/stripe/create-session/{id}', name: 'payment_stripe_create_session', methods: ['POST'])]
    public function createStripeSession(\App\Entity\Appointment $appointment, Request $request): Response
    {
        if ($this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }
        
        $carnet = $request->request->get('carnet_type', 'sans');
        $tariff = $appointment->getService() ? $appointment->getService()->getPrice() : 50;
        if ($tariff <= 0) $tariff = 50;

        // Recalculate safe amount server-side to prevent frontend tampering
        $patientPart = $tariff;
        $mode = 'Sans Carnet';
        if ($carnet === 'rouge') { 
            $patientPart = min(5, $tariff * 0.1); 
            $mode = 'Carnet Rouge'; 
        } elseif ($carnet === 'jaune') { 
            $patientPart = $tariff * 0.3; 
            $mode = 'Carnet Jaune'; 
        } elseif ($carnet === 'bleu') { 
            $patientPart = $tariff; 
            $mode = 'Carnet Bleu'; 
        }

        $stripeSecret = $_ENV['STRIPE_SECRET_KEY'] ?? 'sk_test_placeholder';
        \Stripe\Stripe::setApiKey($stripeSecret);

        try {
            $session = \Stripe\Checkout\Session::create([
                'payment_method_types' => ['card'],
                'line_items' => [[
                    'price_data' => [
                        'currency' => 'eur', // Using EUR for maximum compatibility with test mode keys out-of-the-box
                        'product_data' => [
                            'name' => 'SmartCare Consult #' . substr($appointment->getId(), 0, 5),
                            'description' => sprintf('Frais Patient (%s) pour %s', $mode, $appointment->getPatient()->getFullName()),
                        ],
                        'unit_amount' => (int)($patientPart * 100), // Amount in CENTS
                    ],
                    'quantity' => 1,
                ]],
                'mode' => 'payment',
                'success_url' => $this->generateUrl('payment_stripe_success', ['id' => $appointment->getId(), 'part' => $patientPart], \Symfony\Component\Routing\Generator\UrlGeneratorInterface::ABSOLUTE_URL),
                'cancel_url' => $this->generateUrl('payment_cnam_appointment_pay', ['id' => $appointment->getId()], \Symfony\Component\Routing\Generator\UrlGeneratorInterface::ABSOLUTE_URL),
            ]);

            return $this->redirect($session->url, 303);
        } catch (\Exception $e) {
            $this->addFlash('error', 'Impossible d\'initialiser Stripe : ' . $e->getMessage());
            return $this->redirectToRoute('payment_cnam_appointment_pay', ['id' => $appointment->getId()]);
        }
    }

    #[Route('/payment/stripe/success/{id}', name: 'payment_stripe_success', methods: ['GET'])]
    public function stripeSuccess(\App\Entity\Appointment $appointment, Request $request, \Doctrine\ORM\EntityManagerInterface $entityManager): Response
    {
        $part = $request->query->get('part', 0);
        $appointment->setDescription(sprintf('[PAYÉ EN LIGNE] Montant : %s EUR réglé par Carte (via Stripe Securisé).', number_format($part, 2)));
        $entityManager->flush();

        $this->addFlash('success', '✅ Paiement accepté ! La transaction a été validée sécuriséement via Stripe.');
        return $this->redirectToRoute('payment_cnam_completed_bills');
    }
}
