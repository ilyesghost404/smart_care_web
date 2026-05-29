<?php

namespace App\Service;

use App\Entity\ActivityLog;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

class ActivityMonitoringService
{
    public function __construct(
        private EntityManagerInterface $em,
        private RequestStack $requestStack
    ) {}

    /**
     * Log an action for a specific user with IP, location, and user agent.
     */
    public function log(User $user, string $action, ?string $overrideLocation = null): ActivityLog
    {
        $request = $this->requestStack->getCurrentRequest();
        
        $log = new ActivityLog();
        $log->setUser($user);
        $log->setAction($action);
        
        $ip = $request ? $request->getClientIp() : '127.0.0.1';
        $log->setIpAddress($ip);
        
        $ua = $request ? $request->headers->get('User-Agent') : 'CLI/Agent';
        $log->setUserAgent($ua);

        // Geolocation mocking for demonstration purposes
        if ($overrideLocation) {
            $log->setLocation($overrideLocation);
        } else {
            $cities = ['Tunis', 'Sfax', 'Sousse', 'Bizerte'];
            // Deterministic city based on IP or random for demo
            $log->setLocation($cities[abs(crc32($ip)) % count($cities)]);
        }

        $this->em->persist($log);
        $this->em->flush();

        return $log;
    }
}
