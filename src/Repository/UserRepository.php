<?php

declare(strict_types=1);

namespace BikeBazaar\Repository;

use PDO;
use PDOException;
use RuntimeException;

final class UserRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Find or link the local account represented by a verified Google identity.
     *
     * @return array<string, mixed>
     */
    public function findOrCreateGoogleUser(
        string $subject,
        string $email,
        string $name,
        bool $allowCreate
    ): array
    {
        $user = $this->findByGoogleSubject($subject);
        if ($user === null) {
            $user = $this->findByEmail($email);
        }

        if ($user === null && !$allowCreate) {
            throw new RuntimeException('No account is linked to this Google identity. Sign up first.');
        }

        if ($user !== null) {
            if ($user['google_sub'] !== null && !hash_equals((string) $user['google_sub'], $subject)) {
                throw new RuntimeException('That email is already linked to a different Google account.');
            }

            if ($user['google_sub'] === null) {
                $statement = $this->pdo->prepare(
                    'UPDATE bb_users SET google_sub = :subject WHERE id = :id AND google_sub IS NULL'
                );
                $statement->execute([
                    'subject' => $subject,
                    'id' => (int) $user['id'],
                ]);
                $user = $this->findByGoogleSubject($subject);
            }
        } else {
            $statement = $this->pdo->prepare(
                "INSERT INTO bb_users (full_name, email, email_verified_at, password_hash, google_sub, role)
                 VALUES (:full_name, :email, NOW(), :password_hash, :google_sub, 'both')"
            );

            try {
                $statement->execute([
                    'full_name' => mb_substr($name, 0, 120),
                    'email' => $email,
                    'password_hash' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
                    'google_sub' => $subject,
                ]);
                $user = $this->findByGoogleSubject($subject);
            } catch (PDOException $exception) {
                if ($exception->getCode() !== '23000') {
                    throw $exception;
                }

                $user = $this->findByGoogleSubject($subject) ?? $this->findByEmail($email);
                if ($user === null) {
                    throw $exception;
                }
                if ($user['google_sub'] !== null && !hash_equals((string) $user['google_sub'], $subject)) {
                    throw new RuntimeException('That email is already linked to a different Google account.');
                }
                if ($user['google_sub'] === null) {
                    $link = $this->pdo->prepare(
                        'UPDATE bb_users SET google_sub = :subject WHERE id = :id AND google_sub IS NULL'
                    );
                    $link->execute([
                        'subject' => $subject,
                        'id' => (int) $user['id'],
                    ]);
                    $user = $this->findByGoogleSubject($subject);
                }
            }
        }

        if ($user === null) {
            throw new RuntimeException('The Google account could not be linked. Please try again.');
        }

        if ($user['status'] !== 'active') {
            throw new RuntimeException('This account is inactive. Contact Bike Bazaar support.');
        }

        // Google has already verified this email address.
        $verify = $this->pdo->prepare(
            'UPDATE bb_users SET email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = :id'
        );
        $verify->execute(['id' => (int) $user['id']]);

        return $user;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findByGoogleSubject(string $subject): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, full_name, email, google_sub, role, status
             FROM bb_users WHERE google_sub = :subject LIMIT 1'
        );
        $statement->execute(['subject' => $subject]);
        $user = $statement->fetch();

        return is_array($user) ? $user : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findByEmail(string $email): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, full_name, email, google_sub, role, status
             FROM bb_users WHERE email = :email LIMIT 1'
        );
        $statement->execute(['email' => $email]);
        $user = $statement->fetch();

        return is_array($user) ? $user : null;
    }
}
