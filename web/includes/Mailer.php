<?php

if (basename($_SERVER['SCRIPT_FILENAME']) === basename(__FILE__)) {
    http_response_code(403);
    exit;
}

class Mailer
{
    private string $apiKey;
    private string $fromEmail;
    private string $fromName;

    public function __construct(string $apiKey, string $fromEmail, string $fromName)
    {
        $this->apiKey    = $apiKey;
        $this->fromEmail = $fromEmail;
        $this->fromName  = $fromName;
    }

    /**
     * Send a single email via SendGrid Web API v3.
     */
    public function send(string $toEmail, string $subject, string $body): bool
    {
        $payload = [
            'personalizations' => [
                ['to' => [['email' => $toEmail]]]
            ],
            'from' => [
                'email' => $this->fromEmail,
                'name'  => $this->fromName,
            ],
            'subject' => $subject,
            'content' => [
                ['type' => 'text/plain', 'value' => $body]
            ],
        ];

        $ch = curl_init('https://api.sendgrid.com/v3/mail/send');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $this->apiKey,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            error_log("Mailer: curl error: $curlErr");
            return false;
        }

        // SendGrid returns 202 on success
        if ($httpCode !== 202) {
            error_log("Mailer: SendGrid returned HTTP $httpCode: $response");
            return false;
        }

        return true;
    }
}
