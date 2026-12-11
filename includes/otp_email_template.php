<?php
// ============================================================
//  Branded HTML & Plain-Text OTP Email Template
// ============================================================

/**
 * Renders the branded OTP verification email (HTML + plain-text fallback).
 *
 * @return array{subject: string, html: string, text: string}
 */
function renderOtpEmailTemplate(
    string $recipientName,
    string $otpCode,
    int $expiryMinutes = 5,
    ?string $appName = null,
    ?string $supportEmail = null
): array {
    $brandName    = $appName ?: (defined('APP_NAME') ? APP_NAME : 'Calibration Management System');
    $companyName  = defined('CERT_COMPANY_NAME') && CERT_COMPANY_NAME !== '' ? CERT_COMPANY_NAME : 'SHREEJI INSTRUMENTS';
    $supportAddr  = $supportEmail ?: (defined('SUPPORT_EMAIL') ? SUPPORT_EMAIL : 'info@shreejiinstruments.com');
    $displayName  = trim($recipientName) !== '' ? trim($recipientName) : 'User';

    $safeBrand   = htmlspecialchars($brandName, ENT_QUOTES, 'UTF-8');
    $safeCompany = htmlspecialchars($companyName, ENT_QUOTES, 'UTF-8');
    $safeName    = htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8');
    $safeOtp     = htmlspecialchars($otpCode, ENT_QUOTES, 'UTF-8');
    $safeSupport = htmlspecialchars($supportAddr, ENT_QUOTES, 'UTF-8');
    $year        = date('Y');

    $subject = "Your Login Verification Code | {$brandName}";

    $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{$safeBrand} — Verification Code</title>
</head>
<body style="margin:0;padding:0;background-color:#f0f7f6;font-family:'Inter','Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#004d40;-webkit-font-smoothing:antialiased;">
  <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color:#f0f7f6;padding:28px 12px;">
    <tr>
      <td align="center">
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="max-width:560px;background-color:#ffffff;border:1px solid #b2dfdb;border-radius:10px;overflow:hidden;box-shadow:0 4px 18px rgba(0,77,64,0.08);">
          <!-- Header -->
          <tr>
            <td style="background:linear-gradient(135deg,#00796b 0%,#004d40 100%);background-color:#004d40;padding:24px 28px;text-align:center;">
              <div style="display:inline-block;padding:6px 14px;background-color:rgba(255,255,255,0.14);border:1px solid rgba(255,255,255,0.28);border-radius:20px;color:#e0f2f1;font-size:11px;font-weight:700;letter-spacing:1px;text-transform:uppercase;margin-bottom:10px;">
                Security Verification
              </div>
              <h1 style="margin:0;font-size:21px;line-height:1.3;font-weight:700;color:#ffffff;letter-spacing:0.2px;">
                {$safeBrand}
              </h1>
              <p style="margin:5px 0 0 0;font-size:12px;color:#b2dfdb;letter-spacing:0.5px;">
                {$safeCompany}
              </p>
            </td>
          </tr>

          <!-- Body -->
          <tr>
            <td style="padding:30px 28px 24px 28px;">
              <p style="margin:0 0 14px 0;font-size:15px;line-height:1.5;color:#004d40;font-weight:600;">
                Hello {$safeName},
              </p>
              <p style="margin:0 0 20px 0;font-size:14px;line-height:1.65;color:#00695c;">
                We received a request to sign in to your <strong>{$safeBrand}</strong> account. Use the six-digit verification code below to complete your login:
              </p>

              <!-- OTP Box -->
              <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:0 0 22px 0;">
                <tr>
                  <td align="center" style="background-color:#f0f7f6;border:1.5px dashed #00796b;border-radius:8px;padding:20px 16px;">
                    <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1.2px;color:#5c7c77;margin-bottom:10px;">
                      One-Time Verification Code
                    </div>
                    <div style="display:inline-block;background-color:#ffffff;border:1.5px solid #b2dfdb;border-radius:8px;padding:12px 22px;font-family:'SFMono-Regular',Consolas,'Liberation Mono',Menlo,monospace;font-size:32px;font-weight:800;letter-spacing:8px;padding-left:30px;color:#004d40;line-height:1.2;user-select:all;-webkit-user-select:all;-moz-user-select:all;cursor:pointer;" title="Click to select OTP">{$safeOtp}</div>
                    <div style="margin-top:10px;font-size:11.5px;color:#5c7c77;">
                      Click or tap the code above to select all 6 digits &amp; copy
                    </div>
                    <div style="margin-top:6px;font-size:12px;font-weight:600;color:#00796b;">
                      Valid for {$expiryMinutes} minutes &bull; Single-use only
                    </div>
                  </td>
                </tr>
              </table>

              <!-- Security Warning -->
              <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:0 0 18px 0;">
                <tr>
                  <td style="background-color:#fff8e1;border-left:4px solid #f59e0b;border-radius:6px;padding:12px 14px;">
                    <p style="margin:0;font-size:12.5px;line-height:1.55;color:#7c4f00;">
                      <strong>Security Notice:</strong> Never share this verification code with anyone. Our staff will never ask you for your password or OTP.
                    </p>
                  </td>
                </tr>
              </table>

              <p style="margin:0;font-size:13px;line-height:1.6;color:#5c7c77;">
                If you did not initiate this login attempt, please ignore this email and consider updating your password or contacting your system administrator immediately.
              </p>
            </td>
          </tr>

          <!-- Footer -->
          <tr>
            <td style="background-color:#f8fcfb;border-top:1px solid #e0f2f1;padding:18px 28px;text-align:center;">
              <p style="margin:0 0 4px 0;font-size:12px;font-weight:600;color:#00695c;">
                {$safeCompany} &mdash; {$safeBrand}
              </p>
              <p style="margin:0 0 4px 0;font-size:11.5px;color:#5c7c77;">
                Need assistance? Contact <a href="mailto:{$safeSupport}" style="color:#00796b;text-decoration:none;font-weight:600;">{$safeSupport}</a>
              </p>
              <p style="margin:0;font-size:11px;color:#7f9c97;">
                &copy; {$year} {$safeBrand}. All rights reserved.
              </p>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;

    $text = "Hello {$displayName},\n\n"
        . "Your {$brandName} login verification code is: {$otpCode}\n\n"
        . "This code is valid for {$expiryMinutes} minutes and can only be used once.\n\n"
        . "SECURITY NOTICE: Never share this code with anyone. If you did not initiate this login request, please ignore this email and contact your administrator ({$supportAddr}).\n\n"
        . "--\n"
        . "{$companyName} | {$brandName}\n";

    return [
        'subject' => $subject,
        'html'    => $html,
        'text'    => $text,
    ];
}
