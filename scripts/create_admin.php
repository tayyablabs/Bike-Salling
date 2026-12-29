<?php

declare(strict_types=1);

/*
 * Create or reset an administrator account.
 *
 * Usage:
 *   php scripts/create_admin.php admin@example.com
 *   php scripts/create_admin.php admin@example.com 'StrongPass123' 'Admin Name'
 *
 * When no password is supplied, a strong random password is generated and
 * printed once. This script is CLI-only and refuses HTTP requests.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script can only be run from the command line.\n");
}

require_once __DIR__ . '/../app/bootstrap.php';

$email = strtolower(trim((string) ($argv[1] ?? '')));
$password = (string) ($argv[2] ?? '');
$name = trim((string) ($argv[3] ?? ''));

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php scripts/create_admin.php <email> [password] [full name]\n");
    exit(1);
}

if ($name === '') {
    $name = 'Administrator';
}

if ($password === '') {
    $password = rtrim(strtr(base64_encode(random_bytes(15)), '+/', 'AZ'), '=');
}

if (strlen($password) < 8) {
    fwrite(STDERR, "The password must be at least 8 characters long.\n");
    exit(1);
}

try {
    $pdo = db();
    $hash = password_hash($password, PASSWORD_DEFAULT);

    $existing = $pdo->prepare('SELECT id FROM bb_users WHERE email = :email LIMIT 1');
    $existing->execute(['email' => $email]);
    $userId = $existing->fetchColumn();

    if ($userId !== false) {
        $statement = $pdo->prepare(
            "UPDATE bb_users
             SET full_name = :full_name,
                 password_hash = :password_hash,
                 role = 'admin',
                 status = 'active',
                 email_verified_at = COALESCE(email_verified_at, NOW())
             WHERE id = :id"
        );
        $statement->execute([
            'full_name'     => $name,
            'password_hash' => $hash,
            'id'            => (int) $userId,
        ]);
        echo "Administrator password reset for {$email}.\n";
    } else {
        $statement = $pdo->prepare(
            "INSERT INTO bb_users (full_name, email, password_hash, role, status, email_verified_at)
             VALUES (:full_name, :email, :password_hash, 'admin', 'active', NOW())"
        );
        $statement->execute([
            'full_name'     => $name,
            'email'         => $email,
            'password_hash' => $hash,
        ]);
        echo "Administrator account created.\n";
    }

    echo "Email:    {$email}\n";
    echo "Password: {$password}\n";
    echo "Store this password securely and change it after your first login.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'Could not create the administrator: ' . $exception->getMessage() . "\n");
    exit(1);
}
