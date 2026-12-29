<?php

declare(strict_types=1);

use BikeBazaar\Service\MailService;

const AUTH_TOKEN_EMAIL_VERIFICATION = 'email_verification';
const AUTH_TOKEN_PASSWORD_RESET = 'password_reset';

function mail_service(): MailService
{
    return new MailService((array) config('mail', []));
}

function send_app_mail(string $to, string $subject, string $html): bool
{
    return mail_service()->send($to, $subject, $html);
}

function mail_is_local_log_driver(): bool
{
    return mail_service()->deliveryDriver() === 'log';
}

/**
 * Create a single-use token, replacing any older unused token for that purpose.
 */
function auth_token_create(int $userId, string $purpose, int $ttlSeconds): string
{
    $pdo = db();

    $delete = $pdo->prepare(
        'DELETE FROM bb_user_tokens
         WHERE user_id = :user_id AND purpose = :purpose AND used_at IS NULL'
    );
    $delete->execute([
        'user_id' => $userId,
        'purpose' => $purpose,
    ]);

    $token = bin2hex(random_bytes(32));
    $insert = $pdo->prepare(
        'INSERT INTO bb_user_tokens (user_id, purpose, token_hash, expires_at)
         VALUES (:user_id, :purpose, :token_hash, :expires_at)'
    );
    $insert->execute([
        'user_id'    => $userId,
        'purpose'    => $purpose,
        'token_hash' => hash('sha256', $token),
        'expires_at' => date('Y-m-d H:i:s', time() + max(60, $ttlSeconds)),
    ]);

    return $token;
}

function auth_token_recently_requested(int $userId, string $purpose, int $cooldownSeconds = 60): bool
{
    $statement = db()->prepare(
        'SELECT created_at FROM bb_user_tokens
         WHERE user_id = :user_id AND purpose = :purpose
         ORDER BY created_at DESC, id DESC
         LIMIT 1'
    );
    $statement->execute([
        'user_id' => $userId,
        'purpose' => $purpose,
    ]);
    $createdAt = $statement->fetchColumn();

    if ($createdAt === false || $createdAt === null) {
        return false;
    }

    $timestamp = strtotime((string) $createdAt);

    return $timestamp !== false && $timestamp > time() - $cooldownSeconds;
}

/**
 * @return array<string, mixed>|null
 */
function auth_token_find(string $token, string $purpose): ?array
{
    $token = trim($token);
    if (strlen($token) !== 64 || !ctype_xdigit($token)) {
        return null;
    }

    $statement = db()->prepare(
        'SELECT t.id AS token_id, t.user_id, t.purpose, t.expires_at, t.used_at,
                u.full_name, u.email, u.email_verified_at, u.status
         FROM bb_user_tokens t
         INNER JOIN bb_users u ON u.id = t.user_id
         WHERE t.token_hash = :token_hash
           AND t.purpose = :purpose
           AND t.used_at IS NULL
         LIMIT 1'
    );
    $statement->execute([
        'token_hash' => hash('sha256', strtolower($token)),
        'purpose'    => $purpose,
    ]);
    $row = $statement->fetch();

    return is_array($row) ? $row : null;
}

function auth_token_expired(array $token): bool
{
    $expires = strtotime((string) ($token['expires_at'] ?? ''));

    return $expires === false || $expires < time();
}

function auth_token_invalidate_user(int $userId, string $purpose): void
{
    $statement = db()->prepare(
        'UPDATE bb_user_tokens
         SET used_at = NOW()
         WHERE user_id = :user_id AND purpose = :purpose AND used_at IS NULL'
    );
    $statement->execute([
        'user_id' => $userId,
        'purpose' => $purpose,
    ]);
}

function send_verification_email(int $userId, string $email, string $name): bool
{
    $token = auth_token_create($userId, AUTH_TOKEN_EMAIL_VERIFICATION, 24 * 60 * 60);
    $code = otp_create_code($userId, OTP_PURPOSE_EMAIL_VERIFICATION);
    $url = app_absolute_url('verify-email.php?token=' . rawurlencode($token));
    $codePageUrl = app_absolute_url('verify-email.php?email=' . rawurlencode($email));
    $minutes = (int) ceil(otp_ttl_seconds() / 60);
    $appName = (string) config('app.name', 'Bike Bazaar');
    $safeName = e($name !== '' ? $name : 'there');
    $safeApp = e($appName);
    $safeUrl = e($url);
    $safeCode = e($code);
    $safeCodePageUrl = e($codePageUrl);

    $html = <<<HTML
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><title>Verify your email</title></head>
<body style="margin:0;padding:24px;background:#f8f9fa;font-family:Arial,sans-serif;color:#212529;">
  <div style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #dee2e6;border-radius:10px;padding:32px;">
    <h1 style="margin-top:0;font-size:22px;color:#b91c1c;">{$safeApp}</h1>
    <p>Hello {$safeName},</p>
    <p>Use this one-time code to verify your email address and activate your {$safeApp} account:</p>
    <p style="margin:22px 0;text-align:center;">
      <span style="display:inline-block;padding:14px 24px;border:1px solid #e5e7eb;border-radius:10px;background:#f8fafc;color:#111827;font-size:30px;font-weight:bold;letter-spacing:10px;font-family:Consolas,Menlo,monospace;">{$safeCode}</span>
    </p>
    <p>This code expires in {$minutes} minutes and can be used only once. Enter it on the <a href="{$safeCodePageUrl}">verification page</a>.</p>
    <p style="margin:28px 0;">
      <a href="{$safeUrl}" style="background:#b91c1c;color:#ffffff;padding:12px 22px;border-radius:6px;text-decoration:none;display:inline-block;font-weight:bold;">Or verify with a link</a>
    </p>
    <p style="font-size:13px;color:#6c757d;">The link above expires in 24 hours and can be used once. If the button does not work, copy and paste this link into your browser:</p>
    <p style="font-size:13px;word-break:break-all;"><a href="{$safeUrl}">{$safeUrl}</a></p>
    <p style="font-size:13px;color:#6c757d;">If you did not create this account, you can ignore this email.</p>
  </div>
</body>
</html>
HTML;

    $sent = send_app_mail($email, $appName . ' — your verification code', $html);

    if (!$sent) {
        otp_invalidate($userId, OTP_PURPOSE_EMAIL_VERIFICATION);
        auth_token_invalidate_user($userId, AUTH_TOKEN_EMAIL_VERIFICATION);
    }

    return $sent;
}

/**
 * @return string verified|already|expired|invalid
 */
function email_verification_verify(string $token): string
{
    $row = auth_token_find($token, AUTH_TOKEN_EMAIL_VERIFICATION);
    if ($row === null) {
        return 'invalid';
    }

    if (auth_token_expired($row)) {
        return 'expired';
    }

    $pdo = db();
    $userId = (int) $row['user_id'];

    if ($row['email_verified_at'] === null) {
        $update = $pdo->prepare(
            'UPDATE bb_users SET email_verified_at = NOW() WHERE id = :id AND email_verified_at IS NULL'
        );
        $update->execute(['id' => $userId]);
    }

    auth_token_invalidate_user($userId, AUTH_TOKEN_EMAIL_VERIFICATION);
    otp_invalidate($userId, OTP_PURPOSE_EMAIL_VERIFICATION);

    return $row['email_verified_at'] === null ? 'verified' : 'already';
}

function send_password_reset_email(int $userId, string $email, string $name): bool
{
    $token = auth_token_create($userId, AUTH_TOKEN_PASSWORD_RESET, 60 * 60);
    $code = otp_create_code($userId, OTP_PURPOSE_PASSWORD_RESET);
    $url = app_absolute_url('reset-password.php?token=' . rawurlencode($token));
    $codePageUrl = app_absolute_url('reset-password.php?email=' . rawurlencode($email));
    $minutes = (int) ceil(otp_ttl_seconds() / 60);
    $appName = (string) config('app.name', 'Bike Bazaar');
    $safeName = e($name !== '' ? $name : 'there');
    $safeApp = e($appName);
    $safeUrl = e($url);
    $safeCode = e($code);
    $safeCodePageUrl = e($codePageUrl);

    $html = <<<HTML
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><title>Reset your password</title></head>
<body style="margin:0;padding:24px;background:#f8f9fa;font-family:Arial,sans-serif;color:#212529;">
  <div style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #dee2e6;border-radius:10px;padding:32px;">
    <h1 style="margin-top:0;font-size:22px;color:#b91c1c;">{$safeApp}</h1>
    <p>Hello {$safeName},</p>
    <p>Use this one-time code to reset your {$safeApp} password:</p>
    <p style="margin:22px 0;text-align:center;">
      <span style="display:inline-block;padding:14px 24px;border:1px solid #e5e7eb;border-radius:10px;background:#f8fafc;color:#111827;font-size:30px;font-weight:bold;letter-spacing:10px;font-family:Consolas,Menlo,monospace;">{$safeCode}</span>
    </p>
    <p>This code expires in {$minutes} minutes and can be used only once. Enter it on the <a href="{$safeCodePageUrl}">password reset page</a> to choose a new password.</p>
    <p style="margin:28px 0;">
      <a href="{$safeUrl}" style="background:#b91c1c;color:#ffffff;padding:12px 22px;border-radius:6px;text-decoration:none;display:inline-block;font-weight:bold;">Or reset with a link</a>
    </p>
    <p style="font-size:13px;color:#6c757d;">The link above expires in 1 hour and can be used once. If the button does not work, copy and paste this link into your browser:</p>
    <p style="font-size:13px;word-break:break-all;"><a href="{$safeUrl}">{$safeUrl}</a></p>
    <p style="font-size:13px;color:#6c757d;">If you did not ask for a password reset, ignore this email. Your password has not changed.</p>
  </div>
</body>
</html>
HTML;

    $sent = send_app_mail($email, $appName . ' — reset your password', $html);

    if (!$sent) {
        otp_invalidate($userId, OTP_PURPOSE_PASSWORD_RESET);
        auth_token_invalidate_user($userId, AUTH_TOKEN_PASSWORD_RESET);
    }

    return $sent;
}

/**
 * Update a password and invalidate every unused reset token/OTP for the user.
 *
 * When $tokenId is supplied, the reset link is claimed atomically inside the
 * same transaction so two concurrent submissions cannot both change the password.
 */
function password_reset_consume(int $userId, string $passwordHash, ?int $tokenId = null): void
{
    $pdo = db();

    $pdo->beginTransaction();

    try {
        if ($tokenId !== null) {
            $claim = $pdo->prepare(
                "UPDATE bb_user_tokens
                 SET used_at = NOW()
                 WHERE id = :id
                   AND user_id = :user_id
                   AND purpose = :purpose
                   AND used_at IS NULL
                   AND expires_at >= NOW()"
            );
            $claim->execute([
                'id'       => $tokenId,
                'user_id'  => $userId,
                'purpose'  => AUTH_TOKEN_PASSWORD_RESET,
            ]);

            if ($claim->rowCount() !== 1) {
                throw new RuntimeException('This password reset link is invalid or has already been used.');
            }
        }

        $update = $pdo->prepare('UPDATE bb_users SET password_hash = :password_hash WHERE id = :id');
        $update->execute([
            'password_hash' => $passwordHash,
            'id'            => $userId,
        ]);

        auth_token_invalidate_user($userId, AUTH_TOKEN_PASSWORD_RESET);
        otp_invalidate($userId, OTP_PURPOSE_PASSWORD_RESET);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }
}
