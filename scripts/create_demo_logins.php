<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script can only be run from the command line.\n");
}

require_once __DIR__ . '/../app/bootstrap.php';

$accounts = [
    'admin@bikebazaar.pk' => 'admin',
    'ahmed.raza@bikebazaar.pk' => 'seller',
    'sana.tariq@bikebazaar.pk' => 'buyer',
];
$credentials = [];

try {
    $pdo = db();
    $pdo->beginTransaction();

    $find = $pdo->prepare(
        'SELECT id, role, status FROM bb_users WHERE email = :email LIMIT 1'
    );
    $update = $pdo->prepare(
        'UPDATE bb_users
         SET password_hash = :password_hash,
             email_verified_at = COALESCE(email_verified_at, NOW())
         WHERE id = :id'
    );

    foreach ($accounts as $email => $expectedRole) {
        $find->execute(['email' => $email]);
        $user = $find->fetch();

        if (!$user || $user['role'] !== $expectedRole || $user['status'] !== 'active') {
            throw new RuntimeException('The expected active demo account is missing: ' . $email);
        }

        $password = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
        $update->execute([
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'id' => (int) $user['id'],
        ]);
        $credentials[$email] = $password;
    }

    $pdo->commit();
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fwrite(STDERR, 'Demo credentials were not created: ' . $exception->getMessage() . "\n");
    exit(1);
}

echo "Local demo credentials (passwords are shown once):\n";
foreach ($credentials as $email => $password) {
    echo $email . ' : ' . $password . "\n";
}
echo "These credentials are for local demo use only.\n";
