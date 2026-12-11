<?php
// ============================================================
//  Reusable Transactional Email Service Abstraction
//  Allows swapping email providers without altering auth logic.
// ============================================================

require_once __DIR__ . '/otp_email_template.php';

interface EmailProviderInterface
{
    public function isConfigured(): bool;

    public function getProviderName(): string;

    /**
     * @return array{success: bool, message_id: ?string, error: ?string, http_code: ?int}
     */
    public function send(
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlContent,
        string $textContent
    ): array;
}

class EmailService
{
    private EmailProviderInterface $provider;

    public function __construct(?EmailProviderInterface $provider = null)
    {
        $this->provider = $provider ?? self::createDefaultProvider();
    }

    public static function createDefaultProvider(): EmailProviderInterface
    {
        $driver = strtolower(trim((string)(defined('MAIL_PROVIDER') ? MAIL_PROVIDER : 'brevo')));

        if ($driver === 'brevo') {
            require_once __DIR__ . '/BrevoEmailProvider.php';
            return new BrevoEmailProvider(
                defined('BREVO_API_KEY') ? (string)BREVO_API_KEY : '',
                defined('MAIL_FROM_EMAIL') ? (string)MAIL_FROM_EMAIL : '',
                defined('MAIL_FROM_NAME') ? (string)MAIL_FROM_NAME : 'Calibration Management System'
            );
        }

        throw new RuntimeException("Unsupported mail provider: {$driver}");
    }

    public function getProviderName(): string
    {
        return $this->provider->getProviderName();
    }

    public function isConfigured(): bool
    {
        return $this->provider->isConfigured();
    }

    /**
     * Sends a six-digit login OTP using the branded email template.
     *
     * @return array{success: bool, message_id: ?string, error: ?string, http_code: ?int}
     */
    public function sendOtpEmail(
        string $toEmail,
        string $toName,
        string $otpCode,
        int $expiryMinutes = 5
    ): array {
        $tpl = renderOtpEmailTemplate($toName, $otpCode, $expiryMinutes);
        return $this->provider->send(
            $toEmail,
            $toName,
            $tpl['subject'],
            $tpl['html'],
            $tpl['text']
        );
    }
}
