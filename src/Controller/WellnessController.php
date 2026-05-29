<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class WellnessController extends AbstractController
{
    #[Route('/wellness/tips', name: 'wellness_tips', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function tips(): Response
    {
        // For now, we render static content in the template.
        // In a real scenario, these could be fetched from a database or an external API.
        return $this->render('wellness/tips.html.twig', [
            'categories' => [
                [
                    'id' => 'nutrition',
                    'title' => 'Nutrition & Hydratation',
                    'icon' => '<i class="ri-apple-line"></i>',
                    'color' => '#ef4444',
                    'tips' => [
                        'Buvez au moins 1,5 litre d\'eau par jour pour rester bien hydraté.',
                        'Privilégiez les fruits et légumes de saison pour faire le plein de vitamines.',
                        'Réduisez votre consommation de sucre raffiné et de sel.',
                        'Prenez le temps de bien mâcher vos aliments pour une meilleure digestion.'
                    ]
                ],
                [
                    'id' => 'activity',
                    'title' => 'Activité Physique',
                    'icon' => '<i class="ri-run-line"></i>',
                    'color' => '#10b981',
                    'tips' => [
                        'Marchez au moins 30 minutes par jour à un rythme soutenu.',
                        'Pratiquez des étirements réguliers, surtout si vous travaillez assis.',
                        'Variez vos activités pour solliciter différents groupes musculaires.',
                        'Écoutez votre corps et ne forcez pas en cas de douleur.'
                    ]
                ],
                [
                    'id' => 'sleep',
                    'title' => 'Sommeil & Récupération',
                    'icon' => '<i class="ri-moon-line"></i>',
                    'color' => '#6366f1',
                    'tips' => [
                        'Essayez de dormir entre 7 et 9 heures par nuit.',
                        'Évitez les écrans au moins 1 heure avant de vous coucher.',
                        'Maintenez une température fraîche dans votre chambre (environ 18°C).',
                        'Instaurez un rituel de coucher pour signaler à votre corps qu\'il est temps de dormir.'
                    ]
                ],
                [
                    'id' => 'mental',
                    'title' => 'Bien-être Mental',
                    'icon' => '<i class="ri-mental-health-line"></i>',
                    'color' => '#f59e0b',
                    'tips' => [
                        'Pratiquez la méditation ou la respiration profonde quelques minutes par jour.',
                        'Accordez-vous des moments de déconnexion totale.',
                        'Maintenez des liens sociaux réguliers avec vos proches.',
                        'N\'hésitez pas à exprimer vos émotions et vos ressentis.'
                    ]
                ]
            ]
        ]);
    }
}
