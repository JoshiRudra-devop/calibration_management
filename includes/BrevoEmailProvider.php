<?php
// ============================================================
//  Brevo HTTPS Transactional Email Provider
//  Uses Brevo v3 REST API over HTTPS (no outbound SMTP ports needed)
// ============================================================

require_once __DIR__ . '/EmailService.php';

class BrevoEmailProvider implements EmailProviderInterface
{
    private string $apiKey;
    private string $fromEmail;
    private string $fromName;
    private string $endpoint;
    private int $timeoutSeconds;

    public function __construct(
        string $apiKey,
        string $fromEmail,
        string $fromName = 'Calibration Management System',
        string $endpoint = 'https://api.brevo.com/v3/smtp/email',
        int $timeoutSeconds = 15
    ) {
        $this->apiKey         = trim($apiKey);
        $this->fromEmail      = trim($fromEmail);
        $this->fromName       = trim($fromName) !== '' ? trim($fromName) : 'Calibration Management System';
        $this->endpoint       = $endpoint;
        $this->timeoutSeconds = max(5, $timeoutSeconds);
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== ''
            && filter_var($this->fromEmail, FILTER_VALIDATE_EMAIL) !== false;
    }

    public function getProviderName(): string
    {
        return 'brevo';
    }

    public function send(
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlContent,
        string $textContent
    ): array {
        if (!$this->isConfigured()) {
            error_log('BrevoEmailProvider error: Missing BREVO_API_KEY or valid MAIL_FROM_EMAIL.');
            return [
                'success'    => false,
                'message_id' => null,
                'error'      => 'Email delivery service is not configured.',
                'http_code'  => null,
            ];
        }

        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return [
                'success'    => false,
                'message_id' => null,
                'error'      => 'Invalid recipient email address.',
                'http_code'  => null,
            ];
        }

        if (!function_exists('curl_init')) {
            error_log('BrevoEmailProvider error: PHP cURL extension is unavailable.');
            return [
                'success'    => false,
                'message_id' => null,
                'error'      => 'Server email transport unavailable.',
                'http_code'  => null,
            ];
        }

        $payload = [
            'sender' => [
                'name'  => $this->fromName,
                'email' => $this->fromEmail,
            ],
            'to' => [
                [
                    'email' => $toEmail,
                    'name'  => trim($toName) !== '' ? trim($toName) : $toEmail,
                ],
            ],
            'subject'     => $subject,
            'htmlContent' => $htmlContent,
            'textContent' => $textContent,
        ];

        $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($jsonPayload === false) {
            return [
                'success'    => false,
                'message_id' => null,
                'error'      => 'Failed to encode email payload.',
                'http_code'  => null,
            ];
        }

        $ch = curl_init($this->endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $jsonPayload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
                'Content-Type: application/json',
                'api-key: ' . $this->apiKey,
            ],
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT        => $this->timeoutSeconds,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $responseBody = curl_exec($ch);
        $curlErrNo    = curl_errno($ch);
        $curlError    = curl_error($ch);
        $httpCode     = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($curlErrNo !== 0 || $responseBody === false) {
            error_log("BrevoEmailProvider cURL error ({$curlErrNo}): {$curlError}");
            return [
                'success'          => false,
                'message_id'       => null,
                'error'            => 'Unable to reach email service. Please try again.',
                'http_code'        => null,
                'curl_errno'       => $curlErrNo,
                'provider_code'    => 'curl_' . $curlErrNo,
                'provider_message' => substr(trim((string)$curlError), 0, 200),
            ];
        }

        $decoded = json_decode((string)$responseBody, true);
        if ($httpCode >= 200 && $httpCode < 300) {
            return [
                'success'    => true,
                'message_id' => is_array($decoded) && !empty($decoded['messageId']) ? (string)$decoded['messageId'] : null,
                'error'      => null,
                'http_code'  => $httpCode,
            ];
        }

        $providerCode = is_array($decoded) ? (string)($decoded['code'] ?? '') : '';
        $providerMsg  = is_array($decoded) ? (string)($decoded['message'] ?? '') : '';
        $providerMsg  = preg_replace('/\s+/', ' ', strip_tags($providerMsg));
        $providerMsg  = substr(trim((string)$providerMsg), 0, 200);
        error_log("BrevoEmailProvider HTTP {$httpCode}" . ($providerCode !== '' ? " ({$providerCode})" : ''));

        return [
            'success'          => false,
            'message_id'       => null,
            'error'            => 'Email delivery failed. Please try again or contact support.',
            'http_code'        => $httpCode,
            'provider_code'    => $providerCode,
            'provider_message' => $providerMsg,
        ];
    }
}
