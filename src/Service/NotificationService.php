<?php

namespace App\Service;

use Psr\Log\LoggerInterface;
use Twilio\Rest\Client;

class NotificationService
{
    private ?string $twilioSid;
    private ?string $twilioToken;
    private ?string $fromSms;
    private ?string $fromWhatsApp;
    private ?Client $client = null;

    public function __construct(
        private LoggerInterface $logger,
        ?string $twilioSid = null,
        ?string $twilioToken = null,
        ?string $fromSms = null,
        ?string $fromWhatsApp = null
    ) {
        $this->twilioSid = $twilioSid;
        $this->twilioToken = $twilioToken;
        $this->fromSms = $fromSms;
        $this->fromWhatsApp = $fromWhatsApp;

        if ($this->twilioSid && $this->twilioToken) {

            try {
                // Fix local SSL certificate issue on Windows
                $curlClient = new \Twilio\Http\CurlClient([
                    CURLOPT_SSL_VERIFYPEER => false,
                    CURLOPT_SSL_VERIFYHOST => false
                ]);
                $this->client = new Client($this->twilioSid, $this->twilioToken, null, null, $curlClient);
            } catch (\Exception $e) {
                $this->logger->error('Twilio Client Initialization Failed: ' . $e->getMessage());
            }
        }
    }

    /**
     * Sends an SMS using Twilio SDK.
     */
    public function sendSms(string $to, string $message): bool
    {
        $to = $this->formatPhoneNumber($to);
        
        if (!$this->client || !$this->fromSms) {
            $this->logger->info(sprintf('[MOCK_SMS] To: %s | Msg: %s', $to, $message));
            return true;
        }

        try {
            $this->client->messages->create($to, [
                'from' => $this->fromSms,
                'body' => $message
            ]);
            
            $this->logger->info(sprintf('[SMS_SENT] To: %s', $to));
            return true;
        } catch (\Exception $e) {
            $this->logger->error(sprintf('[SMS_FAILED] To: %s | Error: %s', $to, $e->getMessage()));
            return false;
        }
    }

    /**
     * Sends a WhatsApp message using Twilio SDK.
     */
    public function sendWhatsApp(string $to, string $message): bool
    {
        $to = $this->formatPhoneNumber($to);

        if (!$this->client || !$this->fromWhatsApp) {
            $this->logger->info(sprintf('[MOCK_WA] To: %s | Msg: %s', $to, $message));
            return true;
        }

        try {
            // Ensure numbers have 'whatsapp:' prefix
            $toFormatted = str_starts_with($to, 'whatsapp:') ? $to : 'whatsapp:' . $to;
            $fromFormatted = str_starts_with($this->fromWhatsApp, 'whatsapp:') ? $this->fromWhatsApp : 'whatsapp:' . $this->fromWhatsApp;

            $this->client->messages->create($toFormatted, [
                'from' => $fromFormatted,
                'body' => $message
            ]);

            $this->logger->info(sprintf('[WA_SENT] To: %s', $to));
            return true;
        } catch (\Exception $e) {
            $this->logger->error(sprintf('[WA_FAILED] To: %s | Error: %s', $to, $e->getMessage()));
            return false;
        }
    }

    /**
     * Formats a phone number for Twilio (E.164).
     * Defaults to +216 for 8-digit numbers.
     */
    private function formatPhoneNumber(string $phone): string
    {
        // Strip non-digit characters except +
        $phone = preg_replace('/[^\d+]/', '', $phone);

        // If 8 digits, prepend +216
        if (preg_match('/^[0-9]{8}$/', $phone)) {
            return '+216' . $phone;
        }

        // Ensure it starts with +
        if (!str_starts_with($phone, '+')) {
            return '+' . $phone;
        }

        return $phone;
    }
}
