<?php

declare(strict_types=1);

/**
 * One-time password (OTP) and rate limiting helpers.
 *
 * Security properties:
 * - Codes are 6 digits, generated with a CSPRNG and stored only as an HMAC.
 * - Codes expire quickly, are single-use, and have a small attempt limit.
 * - Account and IP based fixed-window rate limits slow down abuse.
 * - Request cooldown prevents email flooding and accidental duplicate sends.
 */

const OTP_PURPOSE_EMAIL_VERIFICATION = 'email_verification';
const OTP_PURPOSE_PASSWORD_RESET = 'password_reset';

function client_ip(): string
{
    $ip = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));

    return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '0.0.0.0';
}

/**
 * Secret used for OTP HMACs. Production preflight requires BB_APP_KEY.
 */
function otp_secret(): string
{
    $key = trim((string) config('security.app_key', ''));

    if ($key !== '' && !str_starts_with($key, 'CHANGE_ME')) {
        return $key;
    }

    // Local development fallback only. Never rely on this in production.
    return hash('sha256', BASE_PATH . '|bike-bazaar-otp-dev-fallback');
}

function otp_hash_code(string $code): string
{
    return hash_hmac('sha256', $code, otp_secret());
}

function otp_ttl_seconds(): int
{
    return max(120, (int) config('security.otp_ttl', 600));
}

function otp_resend_cooldown_seconds(): int
{
    return max(10, (int) config('security.otp_resend_cooldown', 60));
}

function otp_max_attempts(): int
{
    return max(3, (int) config('security.otp_max_attempts', 5));
}

function otp_normalize_code(string $code): string
{
    return preg_replace('/\D+/', '', $code) ?? '';
}

function duration_label(int $seconds): string
{
    $seconds = max(1, $seconds);

    if ($seconds < 60) {
        return $seconds . ' second' . ($seconds === 1 ? '' : 's');
    }

    $minutes = (int) ceil($seconds / 60);

    return $minutes . ' minute' . ($minutes === 1 ? '' : 's');
}

/**
 * Read the state of a fixed-window rate limit bucket without consuming it.
 *
 * @return array{allowed: bool, retry_after: int, remaining: int}
 */
function rate_limit_status(string $action, string $identifier, int $maxAttempts): array
{
    $maxAttempts = max(1, $maxAttempts);
    $statement = db()->prepare(
        'SELECT attempts, TIMESTAMPDIFF(SECOND, NOW(), expires_at) AS seconds_left
         FROM bb_rate_limits
         WHERE action = :action
           AND identifier_hash = :identifier_hash
           AND expires_at > NOW()
         LIMIT 1'
    );
    $statement->execute([
        'action'          => $action,
        'identifier_hash' => hash('sha256', trim($identifier)),
    ]);
    $row = $statement->fetch();

    if (!is_array($row)) {
        return ['allowed' => true, 'retry_after' => 0, 'remaining' => $maxAttempts];
    }

    $attempts = (int) $row['attempts'];
    $secondsLeft = max(1, (int) $row['seconds_left']);

    if ($attempts >= $maxAttempts) {
        return ['allowed' => false, 'retry_after' => $secondsLeft, 'remaining' => 0];
    }

    return [
        'allowed'     => true,
        'retry_after' => 0,
        'remaining'   => max(0, $maxAttempts - $attempts),
    ];
}

/**
 * Consume one attempt from a fixed-window rate limit bucket.
 *
 * @return array{allowed: bool, retry_after: int, remaining: int}
 */
function rate_limit_consume(string $action, string $identifier, int $maxAttempts, int $windowSeconds): array
{
    $pdo = db();
    $maxAttempts = max(1, $maxAttempts);
    $windowSeconds = max(1, $windowSeconds);
    $identifierHash = hash('sha256', trim($identifier));
    $now = date('Y-m-d H:i:s');
    $expiresAt = date('Y-m-d H:i:s', time() + $windowSeconds);

    for ($try = 0; $try < 3; $try++) {
        try {
            $pdo->beginTransaction();

            $select = $pdo->prepare(
                'SELECT id, attempts, TIMESTAMPDIFF(SECOND, NOW(), expires_at) AS seconds_left
                 FROM bb_rate_limits
                 WHERE action = :action AND identifier_hash = :identifier_hash
                 LIMIT 1 FOR UPDATE'
            );
            $select->execute([
                'action'          => $action,
                'identifier_hash' => $identifierHash,
            ]);
            $row = $select->fetch();

            if (!is_array($row)) {
                $insert = $pdo->prepare(
                    'INSERT INTO bb_rate_limits
                        (action, identifier_hash, attempts, window_started_at, expires_at)
                     VALUES
                        (:action, :identifier_hash, 1, :started_at, :expires_at)'
                );
                $insert->execute([
                    'action'          => $action,
                    'identifier_hash' => $identifierHash,
                    'started_at'      => $now,
                    'expires_at'      => $expiresAt,
                ]);

                // Opportunistic cleanup keeps the bucket table from growing forever.
                $pdo->exec(
                    'DELETE FROM bb_rate_limits
                     WHERE expires_at < DATE_SUB(NOW(), INTERVAL 7 DAY)
                     LIMIT 50'
                );

                $pdo->commit();

                return [
                    'allowed'     => true,
                    'retry_after' => 0,
                    'remaining'   => $maxAttempts - 1,
                ];
            }

            $secondsLeft = (int) $row['seconds_left'];

            if ($secondsLeft <= 0) {
                $update = $pdo->prepare(
                    'UPDATE bb_rate_limits
                     SET attempts = 1, window_started_at = :started_at, expires_at = :expires_at
                     WHERE id = :id'
                );
                $update->execute([
                    'started_at' => $now,
                    'expires_at' => $expiresAt,
                    'id'         => $row['id'],
                ]);
                $pdo->commit();

                return [
                    'allowed'     => true,
                    'retry_after' => 0,
                    'remaining'   => $maxAttempts - 1,
                ];
            }

            if ((int) $row['attempts'] >= $maxAttempts) {
                $pdo->commit();

                return [
                    'allowed'     => false,
                    'retry_after' => max(1, $secondsLeft),
                    'remaining'   => 0,
                ];
            }

            $nextAttempts = (int) $row['attempts'] + 1;
            $update = $pdo->prepare(
                'UPDATE bb_rate_limits SET attempts = :attempts WHERE id = :id'
            );
            $update->execute([
                'attempts' => $nextAttempts,
                'id'       => $row['id'],
            ]);
            $pdo->commit();

            return [
                'allowed'     => true,
                'retry_after' => 0,
                'remaining'   => max(0, $maxAttempts - $nextAttempts),
            ];
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            // A concurrent first request can race on the unique key; retry.
            if ($exception->getCode() === '23000' && $try < 2) {
                continue;
            }

            throw $exception;
        }
    }

    return ['allowed' => false, 'retry_after' => 1, 'remaining' => 0];
}

function rate_limit_reset(string $action, string $identifier): void
{
    $statement = db()->prepare(
        'DELETE FROM bb_rate_limits WHERE action = :action AND identifier_hash = :identifier_hash'
    );
    $statement->execute([
        'action'          => $action,
        'identifier_hash' => hash('sha256', trim($identifier)),
    ]);
}

function otp_seconds_since_last_request(int $userId, string $purpose): ?int
{
    $statement = db()->prepare(
        'SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age_seconds
         FROM bb_otp_codes
         WHERE user_id = :user_id AND purpose = :purpose
         ORDER BY created_at DESC, id DESC
         LIMIT 1'
    );
    $statement->execute([
        'user_id' => $userId,
        'purpose' => $purpose,
    ]);
    $age = $statement->fetchColumn();

    if ($age === false || $age === null) {
        return null;
    }

    return max(0, (int) $age);
}

/**
 * Check cooldown and consume request quotas before sending an OTP email.
 * Pass null user ID (forgot-password for unknown email) to apply IP limits only.
 */
function otp_request_limit_error(?int $userId, string $purpose): ?string
{
    if ($userId !== null) {
        $age = otp_seconds_since_last_request($userId, $purpose);

        if ($age !== null && $age < otp_resend_cooldown_seconds()) {
            $wait = otp_resend_cooldown_seconds() - $age;

            return 'Please wait ' . duration_label($wait) . ' before requesting another code.';
        }

        $userLimit = rate_limit_consume(
            'otp_request_user',
            $userId . '|' . $purpose,
            (int) config('security.otp_max_requests', 5),
            (int) config('security.otp_request_window', 3600)
        );

        if (!$userLimit['allowed']) {
            return 'Too many codes requested for this account. Please try again in '
                . duration_label((int) $userLimit['retry_after']) . '.';
        }
    }

    $ipLimit = rate_limit_consume(
        'otp_request_ip',
        client_ip(),
        (int) config('security.otp_ip_max_requests', 15),
        (int) config('security.otp_ip_window', 3600)
    );

    if (!$ipLimit['allowed']) {
        return 'Too many verification code requests from this connection. Please try again in '
            . duration_label((int) $ipLimit['retry_after']) . '.';
    }

    return null;
}

/**
 * Create a new OTP for a user and purpose, invalidating any older unused code.
 */
function otp_create_code(int $userId, string $purpose): string
{
    if (!in_array($purpose, [OTP_PURPOSE_EMAIL_VERIFICATION, OTP_PURPOSE_PASSWORD_RESET], true)) {
        throw new InvalidArgumentException('Unsupported OTP purpose.');
    }

    $pdo = db();
    $code = (string) random_int(100000, 999999);
    $now = time();

    $pdo->beginTransaction();

    try {
        $invalidate = $pdo->prepare(
            'UPDATE bb_otp_codes SET used_at = NOW()
             WHERE user_id = :user_id AND purpose = :purpose AND used_at IS NULL'
        );
        $invalidate->execute([
            'user_id' => $userId,
            'purpose' => $purpose,
        ]);

        $insert = $pdo->prepare(
            'INSERT INTO bb_otp_codes
                (user_id, purpose, code_hash, expires_at, attempts, max_attempts, request_ip)
             VALUES
                (:user_id, :purpose, :code_hash, :expires_at, 0, :max_attempts, :request_ip)'
        );
        $insert->execute([
            'user_id'      => $userId,
            'purpose'      => $purpose,
            'code_hash'    => otp_hash_code($code),
            'expires_at'   => date('Y-m-d H:i:s', $now + otp_ttl_seconds()),
            'max_attempts' => otp_max_attempts(),
            'request_ip'   => client_ip(),
        ]);

        // Opportunistic cleanup of old records so the table stays small.
        $pdo->exec(
            'DELETE FROM bb_otp_codes
             WHERE expires_at < DATE_SUB(NOW(), INTERVAL 7 DAY)
             LIMIT 200'
        );

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }

    return $code;
}

/**
 * Verify a submitted OTP. Codes are single-use and attempts are counted.
 *
 * @return array{status: string, message: string}
 */
function otp_verify_code(?int $userId, string $purpose, string $code): array
{
    $ipLimit = rate_limit_consume(
        'otp_verify_ip',
        client_ip(),
        (int) config('security.otp_verify_ip_max', 60),
        (int) config('security.otp_verify_window', 900)
    );

    if (!$ipLimit['allowed']) {
        return [
            'status'  => 'throttled',
            'message' => 'Too many incorrect codes from this connection. Please try again in '
                . duration_label((int) $ipLimit['retry_after']) . '.',
        ];
    }

    $code = otp_normalize_code($code);

    if ($userId === null || strlen($code) !== 6) {
        return [
            'status'  => 'invalid',
            'message' => 'That code is invalid or has expired. Request a new code.',
        ];
    }

    $userLimit = rate_limit_consume(
        'otp_verify_user',
        $userId . '|' . $purpose,
        (int) config('security.otp_verify_user_max', 15),
        (int) config('security.otp_verify_window', 900)
    );

    if (!$userLimit['allowed']) {
        return [
            'status'  => 'throttled',
            'message' => 'Too many incorrect code attempts for this account. Please try again in '
                . duration_label((int) $userLimit['retry_after']) . '.',
        ];
    }

    $pdo = db();
    $select = $pdo->prepare(
        'SELECT id, code_hash, attempts, max_attempts,
                TIMESTAMPDIFF(SECOND, NOW(), expires_at) AS seconds_left
         FROM bb_otp_codes
         WHERE user_id = :user_id AND purpose = :purpose AND used_at IS NULL
         ORDER BY created_at DESC, id DESC
         LIMIT 1 FOR UPDATE'
    );

    $pdo->beginTransaction();

    try {
        $select->execute([
            'user_id' => $userId,
            'purpose' => $purpose,
        ]);
        $row = $select->fetch();

        if (!is_array($row)) {
            $pdo->commit();

            return [
                'status'  => 'invalid',
                'message' => 'That code is invalid or has already been used. Request a new code.',
            ];
        }

        $maxAttempts = max(1, (int) $row['max_attempts']);
        $attempts = (int) $row['attempts'];
        $secondsLeft = (int) $row['seconds_left'];

        if ($secondsLeft <= 0) {
            $mark = $pdo->prepare('UPDATE bb_otp_codes SET used_at = NOW() WHERE id = :id');
            $mark->execute(['id' => $row['id']]);
            $pdo->commit();

            return [
                'status'  => 'expired',
                'message' => 'This code has expired. Request a new code.',
            ];
        }

        if ($attempts >= $maxAttempts) {
            $mark = $pdo->prepare('UPDATE bb_otp_codes SET used_at = NOW() WHERE id = :id');
            $mark->execute(['id' => $row['id']]);
            $pdo->commit();

            return [
                'status'  => 'too_many',
                'message' => 'Too many incorrect attempts. Request a new code.',
            ];
        }

        if (!hash_equals((string) $row['code_hash'], otp_hash_code($code))) {
            $attempts++;
            $exhausted = $attempts >= $maxAttempts;
            $sql = 'UPDATE bb_otp_codes SET attempts = :attempts'
                . ($exhausted ? ', used_at = NOW()' : '')
                . ' WHERE id = :id';
            $update = $pdo->prepare($sql);
            $update->execute([
                'attempts' => $attempts,
                'id'       => $row['id'],
            ]);
            $pdo->commit();

            if ($exhausted) {
                return [
                    'status'  => 'too_many',
                    'message' => 'Too many incorrect attempts. Request a new code.',
                ];
            }

            $remaining = $maxAttempts - $attempts;

            return [
                'status'  => 'invalid',
                'message' => 'Incorrect code. ' . $remaining . ' attempt'
                    . ($remaining === 1 ? '' : 's') . ' remaining.',
            ];
        }

        $mark = $pdo->prepare(
            'UPDATE bb_otp_codes SET used_at = NOW()
             WHERE user_id = :user_id AND purpose = :purpose AND used_at IS NULL'
        );
        $mark->execute([
            'user_id' => $userId,
            'purpose' => $purpose,
        ]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }

    return ['status' => 'ok', 'message' => ''];
}

function otp_invalidate(int $userId, string $purpose): void
{
    $statement = db()->prepare(
        'UPDATE bb_otp_codes SET used_at = NOW()
         WHERE user_id = :user_id AND purpose = :purpose AND used_at IS NULL'
    );
    $statement->execute([
        'user_id' => $userId,
        'purpose' => $purpose,
    ]);
}
