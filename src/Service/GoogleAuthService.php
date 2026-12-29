<?php

declare(strict_types=1);

namespace BikeBazaar\Service;

use BikeBazaar\Repository\UserRepository;
use RuntimeException;

final class GoogleAuthService
{
    private UserRepository $users;
    private array $configuration;

    /**
     * @param array<string, mixed> $configuration
     */
    public function __construct(
        UserRepository $users,
        array $configuration
    ) {
        $this->users = $users;
        $this->configuration = $configuration;
    }

    public function authorizationUrl(string $next, bool $allowCreate): string
    {
        $this->assertConfigured();

        $state = bin2hex(random_bytes(32));
        $verifier = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $_SESSION['google_oauth'] = [
            'state' => $state,
            'verifier' => $verifier,
            'started_at' => time(),
            'next' => $next,
            'allow_create' => $allowCreate,
            'flow' => $allowCreate ? 'signup' : 'login',
        ];

        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'client_id' => trim((string) $this->configuration['client_id']),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ]);
    }

    /**
     * Complete the authorization-code flow and return a local user and path.
     *
     * @return array{user: array<string, mixed>, next: string}
     */
    public function authenticate(string $code, string $state): array
    {
        $this->assertConfigured();
        $pending = $_SESSION['google_oauth'] ?? null;
        unset($_SESSION['google_oauth']);

        if (
            !is_array($pending)
            || !isset($pending['state'], $pending['verifier'], $pending['started_at'])
            || !is_string($pending['state'])
            || !is_string($pending['verifier'])
            || !hash_equals($pending['state'], $state)
            || time() - (int) $pending['started_at'] > 600
            || $code === ''
        ) {
            throw new RuntimeException('Google sign-in expired or could not be verified. Please try again.');
        }

        $token = $this->requestJson(
            'https://oauth2.googleapis.com/token',
            [
                'code' => $code,
                'client_id' => trim((string) $this->configuration['client_id']),
                'client_secret' => trim((string) $this->configuration['client_secret']),
                'redirect_uri' => $this->redirectUri(),
                'grant_type' => 'authorization_code',
                'code_verifier' => $pending['verifier'],
            ],
            true
        );

        $accessToken = $token['access_token'] ?? null;
        if (!is_string($accessToken) || $accessToken === '') {
            throw new RuntimeException('Google did not return a valid sign-in token.');
        }

        $profile = $this->requestJson(
            'https://openidconnect.googleapis.com/v1/userinfo',
            ['access_token' => $accessToken],
            false
        );

        $subject = $profile['sub'] ?? null;
        $email = strtolower(trim((string) ($profile['email'] ?? '')));
        $verified = $profile['email_verified'] ?? false;

        if (
            !is_string($subject)
            || $subject === ''
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || !in_array($verified, [true, 'true'], true)
        ) {
            throw new RuntimeException('Google must provide a verified email address to sign in.');
        }

        $name = trim((string) ($profile['name'] ?? ''));
        if ($name === '') {
            $name = strstr($email, '@', true) ?: $email;
        }

        return [
            'user' => $this->users->findOrCreateGoogleUser(
                $subject,
                $email,
                $name,
                (bool) ($pending['allow_create'] ?? false)
            ),
            'next' => safe_local_path((string) ($pending['next'] ?? ''), ''),
        ];
    }

    private function assertConfigured(): void
    {
        foreach (['client_id', 'client_secret'] as $key) {
            if (!isset($this->configuration[$key]) || trim((string) $this->configuration[$key]) === '') {
                throw new RuntimeException('Google sign-in is not configured on this server.');
            }
        }

        $redirectUri = $this->redirectUri();
        $scheme = strtolower((string) parse_url($redirectUri, PHP_URL_SCHEME));
        if ($redirectUri === '' || filter_var($redirectUri, FILTER_VALIDATE_URL) === false
            || !in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException('Google sign-in redirect URI is invalid. Check BB_GOOGLE_REDIRECT_URI.');
        }

        if (!function_exists('curl_init')) {
            throw new RuntimeException('Google sign-in requires the PHP cURL extension.');
        }
    }

    private function redirectUri(): string
    {
        $configured = trim((string) ($this->configuration['redirect_uri'] ?? ''));

        if ($configured !== '') {
            return $configured;
        }

        return function_exists('google_redirect_uri') ? (string) google_redirect_uri() : '';
    }

    /**
     * @param array<string, string> $parameters
     * @return array<string, mixed>
     */
    private function requestJson(string $url, array $parameters, bool $post): array
    {
        $curl = curl_init($url);
        if ($curl === false) {
            throw new RuntimeException('Could not start the Google sign-in request.');
        }

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];

        if ($post) {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = http_build_query($parameters);
            $options[CURLOPT_HTTPHEADER] = ['Accept: application/json'];
        } else {
            $options[CURLOPT_HTTPHEADER] = [
                'Accept: application/json',
                'Authorization: Bearer ' . (string) ($parameters['access_token'] ?? ''),
            ];
        }

        curl_setopt_array($curl, $options);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($curl);
        curl_close($curl);

        if (!is_string($body) || $status < 200 || $status >= 300) {
            error_log('Google OAuth request failed with HTTP status ' . $status . ($curlError !== '' ? ': ' . $curlError : ''));
            throw new RuntimeException('Google sign-in could not be completed. Please try again.');
        }

        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            error_log('Google OAuth returned an invalid JSON response.');
            throw new RuntimeException('Google sign-in returned an invalid response. Please try again.');
        }

        return $decoded;
    }
}
