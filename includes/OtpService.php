<?php
// ============================================================
//  Secure Email OTP Challenge & Rate-Limiting Service
//  - Cryptographically secure 6-digit OTP via random_int()
//  - Keyed HMAC-SHA256 hashing bound to challenge_id & user_id
//  - Constant-time verification via hash_equals()
//  - Atomic verification/consumption via InnoDB FOR UPDATE locks
//  - UTC-consistent expiry and persistent DB rate limiting
// ============================================================

require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/EmailService.php';

class OtpService
{
    private PDO $db;
    private EmailService $mailer;
    private int $expirySeconds;
    private int $maxAttempts;
    private int $resendCooldownSeconds;
    private int $maxRequestsPer15Min;
    private string $hmacSecret;

    public function __construct(
        PDO $db,
        ?EmailService $mailer = null,
        ?string $hmacSecret = null,
        ?int $expirySeconds = null,
        ?int $maxAttempts = null,
        ?int $resendCooldownSeconds = null,
        ?int $maxRequestsPer15Min = null
    ) {
        $this->db = $db;
        ensureOtpSchema($this->db);

        $this->mailer = $mailer ?? new EmailService();
        $this->hmacSecret = trim((string)($hmacSecret ?? (defined('OTP_HMAC_SECRET') ? OTP_HMAC_SECRET : '')));
        $this->expirySeconds = max(60, $expirySeconds ?? (defined('OTP_EXPIRY_SECONDS') ? (int)OTP_EXPIRY_SECONDS : 300));
        $this->maxAttempts = max(1, $maxAttempts ?? (defined('OTP_MAX_ATTEMPTS') ? (int)OTP_MAX_ATTEMPTS : 5));
        $this->resendCooldownSeconds = max(15, $resendCooldownSeconds ?? (defined('OTP_RESEND_COOLDOWN') ? (int)OTP_RESEND_COOLDOWN : 60));
        $this->maxRequestsPer15Min = max(1, $maxRequestsPer15Min ?? (defined('OTP_MAX_REQUESTS_15M') ? (int)OTP_MAX_REQUESTS_15M : 5));
    }

    public function isConfigured(): bool
    {
        return strlen($this->hmacSecret) >= 32 && $this->mailer->isConfigured();
    }

    public function getExpirySeconds(): int
    {
        return $this->expirySeconds;
    }

    public function getResendCooldownSeconds(): int
    {
        return $this->resendCooldownSeconds;
    }

    public function getMaxAttempts(): int
    {
        return $this->maxAttempts;
    }

    public static function maskEmail(string $email): string
    {
        $parts = explode('@', trim($email), 2);
        if (count($parts) !== 2) {
            return '***';
        }
        [$local, $domain] = $parts;
        $visible = strlen($local) <= 2 ? substr($local, 0, 1) : substr($local, 0, 2);
        return $visible . '****@' . $domain;
    }

    public function computeOtpHash(string $challengeId, int $userId, string $otp): string
    {
        if (strlen($this->hmacSecret) < 32) {
            throw new RuntimeException('OTP_HMAC_SECRET is missing or too short.');
        }
        $payload = $challengeId . '|' . $userId . '|' . $otp;
        return hash_hmac('sha256', $payload, $this->hmacSecret);
    }

    /**
     * Checks persistent DB rate limit without incrementing unless $increment is true.
     *
     * @return array{allowed: bool, remaining: int, retry_after: int}
     */
    public function checkRateLimit(string $rlKey, int $maxHits, int $windowSeconds, bool $increment = true): array
    {
        $nowTs  = time();
        $nowUtc = gmdate('Y-m-d H:i:s', $nowTs);
        $startedTx = !$this->db->inTransaction();

        if ($startedTx) {
            $this->db->beginTransaction();
        }

        try {
            $stmt = $this->db->prepare("SELECT id, hits, window_start, locked_until FROM otp_rate_limits WHERE rl_key = ? LIMIT 1 FOR UPDATE");
            $stmt->execute([$rlKey]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                if ($increment) {
                    $this->db->prepare(
                        "INSERT INTO otp_rate_limits (rl_key, hits, window_start, locked_until, updated_at) VALUES (?, 1, ?, NULL, ?)"
                    )->execute([$rlKey, $nowUtc, $nowUtc]);
                }
                if ($startedTx) {
                    $this->db->commit();
                }
                return ['allowed' => true, 'remaining' => max(0, $maxHits - ($increment ? 1 : 0)), 'retry_after' => 0];
            }

            $windowStartTs = strtotime($row['window_start'] . ' UTC') ?: 0;
            $lockedUntilTs = !empty($row['locked_until']) ? (strtotime($row['locked_until'] . ' UTC') ?: 0) : 0;

            if ($lockedUntilTs > $nowTs) {
                if ($startedTx) {
                    $this->db->commit();
                }
                return ['allowed' => false, 'remaining' => 0, 'retry_after' => $lockedUntilTs - $nowTs];
            }

            $hits = (int)$row['hits'];
            if (($nowTs - $windowStartTs) >= $windowSeconds) {
                $hits = 0;
                $windowStartTs = $nowTs;
                $windowStartUtc = $nowUtc;
            } else {
                $windowStartUtc = $row['window_start'];
            }

            if ($hits >= $maxHits) {
                $retryAfter = max(1, $windowSeconds - ($nowTs - $windowStartTs));
                if ($startedTx) {
                    $this->db->commit();
                }
                return ['allowed' => false, 'remaining' => 0, 'retry_after' => $retryAfter];
            }

            if ($increment) {
                $hits++;
                $this->db->prepare(
                    "UPDATE otp_rate_limits SET hits = ?, window_start = ?, locked_until = NULL, updated_at = ? WHERE id = ?"
                )->execute([$hits, $windowStartUtc, $nowUtc, (int)$row['id']]);
            }

            if ($startedTx) {
                $this->db->commit();
            }
            return ['allowed' => true, 'remaining' => max(0, $maxHits - $hits), 'retry_after' => 0];
        } catch (Throwable $e) {
            if ($startedTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function resetRateLimit(string $rlKey): void
    {
        try {
            $this->db->prepare("DELETE FROM otp_rate_limits WHERE rl_key = ?")->execute([$rlKey]);
        } catch (Throwable $e) {
            error_log('resetRateLimit warning: ' . $e->getMessage());
        }
    }

    /**
     * Removes expired / consumed / invalidated OTP rows older than 24 hours.
     */
    public function cleanupExpiredChallenges(int $olderThanHours = 24): int
    {
        try {
            $cutoffUtc = gmdate('Y-m-d H:i:s', time() - ($olderThanHours * 3600));
            $stmt = $this->db->prepare(
                "DELETE FROM otp_challenges
                 WHERE created_at < ?
                   AND (expires_at < ? OR consumed_at IS NOT NULL OR invalidated_at IS NOT NULL)"
            );
            $stmt->execute([$cutoffUtc, $cutoffUtc]);

            $rlCutoffUtc = gmdate('Y-m-d H:i:s', time() - (7 * 86400));
            $this->db->prepare("DELETE FROM otp_rate_limits WHERE updated_at < ?")->execute([$rlCutoffUtc]);

            return $stmt->rowCount();
        } catch (Throwable $e) {
            error_log('OTP cleanup warning: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Issues a new OTP challenge and delivers it to the user's verified registered email.
     * Never accepts an email supplied from login form input.
     *
     * @param array $userRow Row from `users` table (id, name, email, email_verified, ...)
     * @return array<string, mixed>
     */
    public function issueChallenge(array $userRow, string $ip, string $userAgent = '', bool $isResend = false): array
    {
        $userId = (int)($userRow['id'] ?? 0);
        $email  = strtolower(trim((string)($userRow['email'] ?? '')));
        $name   = (string)($userRow['name'] ?? 'User');

        if ($userId <= 0 || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [
                'success' => false,
                'code'    => 'NO_VALID_EMAIL',
                'message' => 'Your account does not have a valid registered email address. Please contact the administrator.',
            ];
        }

        if (strlen($this->hmacSecret) < 32) {
            error_log('OtpService error: OTP_HMAC_SECRET is missing or shorter than 32 characters.');
            return [
                'success' => false,
                'code'    => 'CONFIG_ERROR',
                'message' => 'Authentication security configuration is incomplete. Please contact support.',
            ];
        }

        if (!$this->mailer->isConfigured()) {
            error_log('OtpService error: Email provider is not configured.');
            return [
                'success' => false,
                'code'    => 'MAILER_NOT_CONFIGURED',
                'message' => 'Email delivery service is not configured. Please contact the administrator.',
            ];
        }

        // Enforce 60s cooldown on resend and rapid repeated OTP login requests
        $cooldown = $this->getResendWaitSeconds($userId);
        if ($cooldown > 0) {
            logAudit($userId, 'OTP_RATE_LIMITED', 'otp_challenges', null, ['reason' => $isResend ? 'resend_cooldown' : 'request_cooldown', 'retry_after' => $cooldown], "OTP cooldown active for User #{$userId} ({$cooldown}s left)", $this->db);
            return [
                'success'     => false,
                'code'        => 'COOLDOWN_ACTIVE',
                'retry_after' => $cooldown,
                'message'     => "Please wait {$cooldown} second(s) before requesting another verification code.",
            ];
        }

        // Enforce account-level (5 per 15 min) and IP-level (15 per 15 min) OTP request limits
        $userRl = $this->checkRateLimit('otp_req:user:' . $userId, $this->maxRequestsPer15Min, 900, false);
        if (!$userRl['allowed']) {
            $mins = (int)ceil($userRl['retry_after'] / 60);
            logAudit($userId, 'OTP_RATE_LIMITED', 'otp_challenges', null, ['scope' => 'account', 'retry_after' => $userRl['retry_after']], "Account OTP request limit reached for User #{$userId}", $this->db);
            return [
                'success'     => false,
                'code'        => 'ACCOUNT_RATE_LIMIT',
                'retry_after' => $userRl['retry_after'],
                'message'     => "Too many verification code requests for this account. Please try again in {$mins} minute(s).",
            ];
        }

        $ipRl = $this->checkRateLimit('otp_req:ip:' . $ip, 15, 900, false);
        if (!$ipRl['allowed']) {
            $mins = (int)ceil($ipRl['retry_after'] / 60);
            logAudit($userId, 'OTP_RATE_LIMITED', 'otp_challenges', null, ['scope' => 'ip', 'ip' => $ip, 'retry_after' => $ipRl['retry_after']], "IP OTP request limit reached from {$ip}", $this->db);
            return [
                'success'     => false,
                'code'        => 'IP_RATE_LIMIT',
                'retry_after' => $ipRl['retry_after'],
                'message'     => "Too many verification requests from your network. Please wait {$mins} minute(s).",
            ];
        }

        // Opportunistic cleanup of old records
        if (random_int(1, 10) === 1) {
            $this->cleanupExpiredChallenges(24);
        }

        // Generate cryptographically secure 6-digit OTP and challenge ID
        $challengeId = bin2hex(random_bytes(32));
        $otpCode     = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $otpHash     = $this->computeOtpHash($challengeId, $userId, $otpCode);

        $nowTs      = time();
        $nowUtc     = gmdate('Y-m-d H:i:s', $nowTs);
        $expiresUtc = gmdate('Y-m-d H:i:s', $nowTs + $this->expirySeconds);
        $uaTrimmed  = $userAgent !== '' ? substr($userAgent, 0, 255) : null;

        // Increment rate-limit counters before sending so failed floods cannot bypass quota
        $this->checkRateLimit('otp_req:user:' . $userId, $this->maxRequestsPer15Min, 900, true);
        $this->checkRateLimit('otp_req:ip:' . $ip, 15, 900, true);

        $this->db->prepare("
            INSERT INTO otp_challenges
              (user_id, challenge_id, email, otp_hash, ip_address, user_agent, expires_at, attempts, max_attempts, last_resent_at, resend_count, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)
        ")->execute([
            $userId,
            $challengeId,
            $email,
            $otpHash,
            substr($ip, 0, 45),
            $uaTrimmed,
            $expiresUtc,
            $this->maxAttempts,
            $isResend ? $nowUtc : null,
            $isResend ? 1 : 0,
            $nowUtc,
        ]);
        $newRowId = (int)$this->db->lastInsertId();

        $expiryMinutes = max(1, (int)round($this->expirySeconds / 60));
        $sendResult = $this->mailer->sendOtpEmail($email, $name, $otpCode, $expiryMinutes);

        // Clear plaintext OTP from memory promptly
        $otpCode = '';

        if (empty($sendResult['success'])) {
            // Invalidate the undelivered challenge so we never leave an orphaned un-delivered code
            $this->db->prepare("UPDATE otp_challenges SET invalidated_at = ? WHERE id = ?")
                     ->execute([gmdate('Y-m-d H:i:s'), $newRowId]);

            logAudit(
                $userId,
                'OTP_DELIVERY_FAILED',
                'otp_challenges',
                $newRowId,
                [
                    'provider'         => $this->mailer->getProviderName(),
                    'http_code'        => $sendResult['http_code'] ?? null,
                    'provider_code'    => $sendResult['provider_code'] ?? null,
                    'provider_message' => $sendResult['provider_message'] ?? null,
                    'curl_errno'       => $sendResult['curl_errno'] ?? null,
                    'masked'           => self::maskEmail($email),
                ],
                "OTP email delivery failed for User #{$userId} via " . $this->mailer->getProviderName() . (!empty($sendResult['http_code']) ? " (HTTP {$sendResult['http_code']})" : (!empty($sendResult['provider_code']) ? " ({$sendResult['provider_code']})" : '')),
                $this->db
            );

            return [
                'success' => false,
                'code'    => 'DELIVERY_FAILED',
                'message' => $sendResult['error'] ?? 'Failed to send verification email. Please try again.',
            ];
        }

        // Only after successful email delivery, invalidate any older active OTP challenges for this user
        $this->db->prepare(
            "UPDATE otp_challenges
             SET invalidated_at = ?
             WHERE user_id = ? AND id != ? AND consumed_at IS NULL AND invalidated_at IS NULL"
        )->execute([$nowUtc, $userId, $newRowId]);

        logAudit(
            $userId,
            $isResend ? 'OTP_RESENT' : 'OTP_REQUESTED',
            'otp_challenges',
            $newRowId,
            [
                'provider'   => $this->mailer->getProviderName(),
                'message_id' => $sendResult['message_id'] ?? null,
                'masked'     => self::maskEmail($email),
            ],
            ($isResend ? 'Resent' : 'Sent') . " login OTP to " . self::maskEmail($email) . " for User #{$userId}",
            $this->db
        );

        return [
            'success'         => true,
            'challenge_id'    => $challengeId,
            'masked_email'    => self::maskEmail($email),
            'expires_at'      => $expiresUtc,
            'expires_in'      => $this->expirySeconds,
            'resend_cooldown' => $this->resendCooldownSeconds,
        ];
    }

    /**
     * Returns seconds remaining on the resend cooldown for a user (0 if ready).
     */
    public function getResendWaitSeconds(int $userId): int
    {
        $stmt = $this->db->prepare(
            "SELECT created_at, last_resent_at
             FROM otp_challenges
             WHERE user_id = ? AND invalidated_at IS NULL AND consumed_at IS NULL
             ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            // Also check most recent challenge even if invalidated (e.g., due to max attempts)
            $stmt2 = $this->db->prepare(
                "SELECT created_at, last_resent_at FROM otp_challenges WHERE user_id = ? ORDER BY id DESC LIMIT 1"
            );
            $stmt2->execute([$userId]);
            $row = $stmt2->fetch(PDO::FETCH_ASSOC);
        }

        if (!$row) {
            return 0;
        }

        $refUtc = !empty($row['last_resent_at']) ? $row['last_resent_at'] : $row['created_at'];
        $refTs  = strtotime($refUtc . ' UTC') ?: 0;
        $elapsed = time() - $refTs;

        return $elapsed < $this->resendCooldownSeconds
            ? ($this->resendCooldownSeconds - $elapsed)
            : 0;
    }

    /**
     * Fetches remaining expiry / attempts / cooldown metadata for a pending challenge (no secret/OTP data).
     */
    public function getChallengeStatus(int $userId, string $challengeId): ?array
    {
        if ($userId <= 0 || $challengeId === '') {
            return null;
        }
        $stmt = $this->db->prepare(
            "SELECT id, email, expires_at, attempts, max_attempts, consumed_at, invalidated_at, created_at
             FROM otp_challenges
             WHERE challenge_id = ? AND user_id = ? LIMIT 1"
        );
        $stmt->execute([$challengeId, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        $nowTs     = time();
        $expiresTs = strtotime($row['expires_at'] . ' UTC') ?: 0;
        $expiresIn = max(0, $expiresTs - $nowTs);

        return [
            'masked_email'       => self::maskEmail($row['email']),
            'expires_in'         => $expiresIn,
            'is_expired'         => $expiresIn <= 0,
            'is_consumed'        => $row['consumed_at'] !== null,
            'is_invalidated'     => $row['invalidated_at'] !== null,
            'attempts'           => (int)$row['attempts'],
            'max_attempts'       => (int)$row['max_attempts'],
            'attempts_remaining' => max(0, (int)$row['max_attempts'] - (int)$row['attempts']),
            'resend_cooldown'    => $this->getResendWaitSeconds($userId),
        ];
    }

    /**
     * Atomically verifies and consumes an OTP challenge.
     * Uses InnoDB FOR UPDATE row locking to prevent simultaneous reuse race conditions.
     *
     * @return array<string, mixed>
     */
    public function verifyChallenge(int $userId, string $challengeId, string $otpInput, string $ip): array
    {
        $otpClean = preg_replace('/\s+/', '', trim($otpInput));

        if ($userId <= 0 || !preg_match('/^[a-f0-9]{64}$/', $challengeId)) {
            return [
                'success' => false,
                'code'    => 'INVALID_CHALLENGE',
                'message' => 'Your verification session is invalid or expired. Please log in again.',
            ];
        }

        if (strlen($this->hmacSecret) < 32) {
            return [
                'success' => false,
                'code'    => 'CONFIG_ERROR',
                'message' => 'Authentication security configuration is incomplete.',
            ];
        }

        // IP-level brute-force guard for OTP verification
        $ipVerifyRl = $this->checkRateLimit('otp_verify:ip:' . $ip, 25, 900, true);
        if (!$ipVerifyRl['allowed']) {
            $mins = (int)ceil($ipVerifyRl['retry_after'] / 60);
            logAudit($userId, 'OTP_RATE_LIMITED', 'otp_challenges', null, ['scope' => 'verify_ip', 'ip' => $ip], "IP verification rate limit exceeded from {$ip}", $this->db);
            return [
                'success'     => false,
                'code'        => 'IP_RATE_LIMIT',
                'retry_after' => $ipVerifyRl['retry_after'],
                'message'     => "Too many verification attempts from your IP. Please try again in {$mins} minute(s).",
            ];
        }

        $nowTs  = time();
        $nowUtc = gmdate('Y-m-d H:i:s', $nowTs);

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                "SELECT * FROM otp_challenges WHERE challenge_id = ? AND user_id = ? LIMIT 1 FOR UPDATE"
            );
            $stmt->execute([$challengeId, $userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                $this->db->rollBack();
                logAudit($userId, 'OTP_VERIFY_FAILED', 'otp_challenges', null, ['reason' => 'challenge_not_found'], "OTP verification failed: challenge not found for User #{$userId}", $this->db);
                return [
                    'success' => false,
                    'code'    => 'INVALID_CHALLENGE',
                    'message' => 'Verification challenge not found. Please log in again.',
                ];
            }

            $rowId = (int)$row['id'];

            if ($row['consumed_at'] !== null) {
                $this->db->rollBack();
                logAudit($userId, 'OTP_VERIFY_FAILED', 'otp_challenges', $rowId, ['reason' => 'already_consumed'], "OTP replay attempt on consumed challenge #{$rowId}", $this->db);
                return [
                    'success' => false,
                    'code'    => 'ALREADY_USED',
                    'message' => 'This verification code has already been used. Please request a new code.',
                ];
            }

            if ($row['invalidated_at'] !== null) {
                $this->db->rollBack();
                logAudit($userId, 'OTP_VERIFY_FAILED', 'otp_challenges', $rowId, ['reason' => 'invalidated'], "Attempted use of invalidated OTP challenge #{$rowId}", $this->db);
                return [
                    'success' => false,
                    'code'    => 'INVALIDATED',
                    'message' => 'This verification code is no longer valid. Please use the latest code or request a new one.',
                ];
            }

            $expiresTs = strtotime($row['expires_at'] . ' UTC') ?: 0;
            if ($expiresTs <= $nowTs) {
                $this->db->prepare("UPDATE otp_challenges SET invalidated_at = ? WHERE id = ?")
                         ->execute([$nowUtc, $rowId]);
                $this->db->commit();
                logAudit($userId, 'OTP_VERIFY_FAILED', 'otp_challenges', $rowId, ['reason' => 'expired'], "Expired OTP submitted for User #{$userId}", $this->db);
                return [
                    'success' => false,
                    'code'    => 'EXPIRED',
                    'message' => 'This verification code has expired. Please click Resend OTP to receive a new code.',
                ];
            }

            $attempts    = (int)$row['attempts'];
            $maxAttempts = (int)$row['max_attempts'];
            if ($attempts >= $maxAttempts) {
                $this->db->prepare("UPDATE otp_challenges SET invalidated_at = ? WHERE id = ?")
                         ->execute([$nowUtc, $rowId]);
                $this->db->commit();
                logAudit($userId, 'OTP_MAX_ATTEMPTS', 'otp_challenges', $rowId, ['attempts' => $attempts], "Max OTP attempts exceeded for challenge #{$rowId}", $this->db);
                return [
                    'success'            => false,
                    'code'               => 'MAX_ATTEMPTS',
                    'attempts_remaining' => 0,
                    'message'            => 'Maximum verification attempts exceeded. Please request a new verification code.',
                ];
            }

            $isValidFormat = (bool)preg_match('/^\d{6}$/', $otpClean);
            $expectedHash  = $isValidFormat ? $this->computeOtpHash($challengeId, $userId, $otpClean) : '';
            $isMatch       = $isValidFormat && hash_equals((string)$row['otp_hash'], $expectedHash);

            if (!$isMatch) {
                $newAttempts = $attempts + 1;
                $remaining   = max(0, $maxAttempts - $newAttempts);

                if ($newAttempts >= $maxAttempts) {
                    $this->db->prepare("UPDATE otp_challenges SET attempts = ?, invalidated_at = ? WHERE id = ?")
                             ->execute([$newAttempts, $nowUtc, $rowId]);
                    $this->db->commit();
                    logAudit($userId, 'OTP_MAX_ATTEMPTS', 'otp_challenges', $rowId, ['attempts' => $newAttempts], "Incorrect OTP locked challenge #{$rowId} after {$newAttempts} attempts", $this->db);
                    return [
                        'success'            => false,
                        'code'               => 'MAX_ATTEMPTS',
                        'attempts_remaining' => 0,
                        'message'            => 'Maximum incorrect attempts reached. Please click Resend OTP to receive a new verification code.',
                    ];
                }

                $this->db->prepare("UPDATE otp_challenges SET attempts = ? WHERE id = ?")
                         ->execute([$newAttempts, $rowId]);
                $this->db->commit();

                logAudit($userId, 'OTP_VERIFY_FAILED', 'otp_challenges', $rowId, ['reason' => 'mismatch', 'attempts' => $newAttempts, 'remaining' => $remaining], "Invalid OTP entered for User #{$userId} ({$remaining} attempts left)", $this->db);
                return [
                    'success'            => false,
                    'code'               => 'INVALID_OTP',
                    'attempts_remaining' => $remaining,
                    'message'            => "Invalid verification code. {$remaining} attempt(s) remaining.",
                ];
            }

            // Atomic consumption
            $consumeStmt = $this->db->prepare(
                "UPDATE otp_challenges
                 SET consumed_at = ?
                 WHERE id = ? AND consumed_at IS NULL AND invalidated_at IS NULL"
            );
            $consumeStmt->execute([$nowUtc, $rowId]);

            if ($consumeStmt->rowCount() !== 1) {
                $this->db->rollBack();
                return [
                    'success' => false,
                    'code'    => 'ALREADY_USED',
                    'message' => 'This verification code has already been used.',
                ];
            }

            $this->db->commit();
            $this->resetRateLimit('otp_verify:ip:' . $ip);

            logAudit($userId, 'OTP_VERIFIED', 'otp_challenges', $rowId, ['masked' => self::maskEmail((string)$row['email'])], "OTP verified successfully for User #{$userId}", $this->db);

            return [
                'success' => true,
                'code'    => 'VERIFIED',
                'message' => 'Verification successful.',
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('OtpService::verifyChallenge error: ' . $e->getMessage());
            return [
                'success' => false,
                'code'    => 'SYSTEM_ERROR',
                'message' => 'Verification could not be completed due to a system error.',
            ];
        }
    }

    /**
     * Invalidates a pending challenge (e.g. when user clicks Back to Login).
     */
    public function invalidateChallenge(int $userId, string $challengeId): void
    {
        if ($userId <= 0 || $challengeId === '') {
            return;
        }
        try {
            $nowUtc = gmdate('Y-m-d H:i:s');
            $stmt = $this->db->prepare(
                "UPDATE otp_challenges SET invalidated_at = ?
                 WHERE challenge_id = ? AND user_id = ? AND consumed_at IS NULL AND invalidated_at IS NULL"
            );
            $stmt->execute([$nowUtc, $challengeId, $userId]);
            if ($stmt->rowCount() > 0) {
                logAudit($userId, 'OTP_CANCELLED', 'otp_challenges', null, null, "Pending OTP challenge cancelled for User #{$userId}", $this->db);
            }
        } catch (Throwable $e) {
            error_log('invalidateChallenge warning: ' . $e->getMessage());
        }
    }
}
