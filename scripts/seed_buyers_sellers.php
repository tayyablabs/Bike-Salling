<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once __DIR__ . '/../app/bootstrap.php';

/**
 * Create 100 demo buyers and 100 demo sellers without changing existing users.
 * Generated passwords are written once to /home/azureuser/demo_users_credentials.txt.
 */
$pdo = db();

function seed_demo_account(PDO $pdo, string $role, int $n, bool $verified): ?array
{
    $label = ucfirst($role) . ' ' . str_pad((string) $n, 3, '0', STR_PAD_LEFT);
    $email = $role . str_pad((string) $n, 3, '0', STR_PAD_LEFT) . '@demo.bikebazaar.test';

    $find = $pdo->prepare('SELECT id FROM bb_users WHERE email = :email LIMIT 1');
    $find->execute(['email' => $email]);
    if ($find->fetchColumn() !== false) {
        return null;
    }

    $password = rtrim(strtr(base64_encode(random_bytes(15)), '+/', '-_'), '=');
    $isSeller = $role === 'seller';

    $stmt = $pdo->prepare(
        "INSERT INTO bb_users
            (full_name, email, email_verified_at, phone, business_name, business_address,
             city, seller_bio, bank_name, bank_account_title, bank_account_number,
             bank_verification_status, bank_verified_at, password_hash, role, status,
             verification_status, verified_at, verification_note, trust_status)
         VALUES
            (:full_name, :email, NOW(), :phone, :business_name, :business_address,
             :city, :seller_bio, :bank_name, :bank_account_title, :bank_account_number,
             :bank_verification_status, :bank_verified_at, :password_hash, :role, 'active',
             :verification_status, :verified_at, :verification_note, 'normal')"
    );
    $stmt->execute([
        'full_name' => $label,
        'email' => $email,
        'phone' => '+92 300 ' . str_pad((string) (1000000 + $n), 7, '0', STR_PAD_LEFT),
        'business_name' => $isSeller ? $label . ' Motors' : null,
        'business_address' => $isSeller ? 'Demo Market, Gujranwala' : null,
        'city' => $n % 3 === 0 ? 'Lahore' : ($n % 3 === 1 ? 'Gujranwala' : 'Sialkot'),
        'seller_bio' => $isSeller ? 'Demo seller account for testing listings, verification, orders, and payouts.' : null,
        'bank_name' => $isSeller ? 'Demo Bank' : null,
        'bank_account_title' => $isSeller ? $label : null,
        'bank_account_number' => $isSeller ? 'PK-DEMO-' . str_pad((string) $n, 6, '0', STR_PAD_LEFT) : null,
        'bank_verification_status' => $isSeller ? ($verified ? 'verified' : 'pending') : 'unverified',
        'bank_verified_at' => $isSeller && $verified ? date('Y-m-d H:i:s') : null,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'role' => $role,
        'verification_status' => $isSeller ? ($verified ? 'verified' : 'pending') : 'unverified',
        'verified_at' => $isSeller && $verified ? date('Y-m-d H:i:s') : null,
        'verification_note' => $isSeller ? ($verified ? 'Seeded seller verified.' : 'Seeded seller awaiting admin verification.') : null,
    ]);

    return ['role' => $role, 'email' => $email, 'password' => $password];
}

$rows = [];
$created = 0;
$skipped = 0;

try {
    $pdo->beginTransaction();
    for ($n = 1; $n <= 100; $n++) {
        $r = seed_demo_account($pdo, 'buyer', $n, false);
        if ($r === null) {
            $skipped++;
        } else {
            $rows[] = $r;
            $created++;
        }
    }
    for ($n = 1; $n <= 100; $n++) {
        $r = seed_demo_account($pdo, 'seller', $n, $n % 5 !== 0);
        if ($r === null) {
            $skipped++;
        } else {
            $rows[] = $r;
            $created++;
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Seed failed: ' . $e->getMessage() . "\n");
    exit(1);
}

$file = '/home/azureuser/demo_users_credentials.txt';
if ($rows !== []) {
    $lines = "role\temail\tpassword\n";
    foreach ($rows as $r) {
        $lines .= $r['role'] . "\t" . $r['email'] . "\t" . $r['password'] . "\n";
    }
    file_put_contents($file, $lines);
    @chmod($file, 0600);
}

echo "Created {$created} accounts; skipped {$skipped} existing accounts.\n";
if ($rows !== []) {
    echo "Credentials saved to {$file}\n";
} else {
    echo "No new accounts created; existing credentials file left unchanged.\n";
}
