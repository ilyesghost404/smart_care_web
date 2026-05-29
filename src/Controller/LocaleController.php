<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class LocaleController extends AbstractController
{
    #[Route('/switch-locale/{locale}', name: 'switch_locale')]
    public function switchLocale(string $locale, Request $request): Response
    {
        // Validate allowed locales
        if (!in_array($locale, ['en', 'fr', 'tn'])) {
            $locale = 'fr';
        }

        // Store preference in the session
        $request->getSession()->set('_locale', $locale);

        // Set default locale on current request for immediate usage on redirect
        $request->setLocale($locale);

        // Redirect back to where they came from, or fallback to root
        $referer = $request->headers->get('referer');
        return $this->redirect($referer ?: $this->generateUrl('dashboard_index'));
    }
}
