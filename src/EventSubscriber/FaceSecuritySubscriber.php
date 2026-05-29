<?php

namespace App\EventSubscriber;

use App\Entity\User;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Bundle\SecurityBundle\Security;

class FaceSecuritySubscriber implements EventSubscriberInterface
{
    public function __construct(
        private Security $security,
        private UrlGeneratorInterface $urlGenerator
    ) {}

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $route = $request->attributes->get('_route');

        // Allow these routes for enrollment and verification
        $allowedRoutes = ['app_face_verify', 'doctor_face_enroll', 'api_face_confirm', 'api_face_save', 'app_logout', '_wdt', '_profiler'];
        if (in_array($route, $allowedRoutes)) {
            return;
        }

        $user = $this->security->getUser();
        
        if ($user instanceof User && $this->security->isGranted('ROLE_DOCTOR')) {
            // If they have a face enrolled but hasn't verified this session
            if ($user->getFaceDescriptor() && !$request->getSession()->get('face_verified')) {
                $event->setResponse(new RedirectResponse($this->urlGenerator->generate('app_face_verify')));
            }
        }
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => 'onKernelRequest',
        ];
    }
}
