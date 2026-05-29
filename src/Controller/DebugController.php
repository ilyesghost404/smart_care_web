<?php

namespace App\Controller;

use App\Service\NotificationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class DebugController extends AbstractController
{
    #[Route('/test-sms', name: 'app_test_sms')]
    public function testSms(Request $request, NotificationService $notificationService): Response
    {
        $phone = $request->query->get('phone');
        $message = $request->query->get('msg', 'Test message from SmartCare Debug');

        if (!$phone) {
            return new Response('Please provide a phone number: /test-sms?phone=XXXXXXXX');
        }

        $result = $notificationService->sendSms($phone, $message);

        if ($result) {
            return new Response('SMS request processed. Check logs for details.');
        }

        return new Response('SMS request failed. Check logs for the error message.');
    }
}
