<?php

declare(strict_types=1);

namespace BikeBazaar\Controller;

use BikeBazaar\Repository\UserRepository;
use BikeBazaar\Service\GoogleAuthService;
use RuntimeException;

final class GoogleAuthController
{
    public function start(): void
    {
        if (is_logged_in()) {
            redirect(app_route_url('index.php'));
        }

        $flow = (string) ($_POST['flow'] ?? $_GET['flow'] ?? 'login');
        if (!in_array($flow, ['login', 'signup'], true)) {
            flash('Choose Google sign-in or sign-up to continue.', 'error');
            redirect(app_route_url('login.php'));
        }

        if ($flow === 'signup') {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                http_response_code(405);
                header('Allow: POST');
                echo 'Google sign-up must be submitted from the sign-up form.';
                return;
            }

            verify_csrf();
            if (!isset($_POST['accept_terms'])) {
                flash('Accept the terms and privacy policy before creating an account.', 'error');
                redirect(app_route_url('signup.php'));
            }
        }

        try {
            $service = $this->service();
            redirect($service->authorizationUrl(
                safe_local_path((string) ($_GET['next'] ?? $_POST['next'] ?? ''), ''),
                $flow === 'signup'
            ));
        } catch (RuntimeException $exception) {
            error_log('Google sign-in could not start: ' . $exception->getMessage());
            flash($exception->getMessage(), 'error');
            redirect(app_route_url($flow === 'signup' ? 'signup.php' : 'login.php'));
        }
    }

    public function callback(): void
    {
        $pendingFlow = (string) ($_SESSION['google_oauth']['flow'] ?? 'login');
        $returnPage = $pendingFlow === 'signup' ? 'signup.php' : 'login.php';

        if (isset($_GET['error'])) {
            unset($_SESSION['google_oauth']);
            flash('Google sign-in was cancelled or denied.', 'error');
            redirect(app_route_url($returnPage));
        }

        try {
            $result = $this->service()->authenticate(
                (string) ($_GET['code'] ?? ''),
                (string) ($_GET['state'] ?? '')
            );
            login_user($result['user']);
            flash('Welcome, ' . $result['user']['full_name'] . '.');

            if ($result['next'] !== '') {
                redirect(app_route_url($result['next']));
            }

            redirect(app_route_url(is_admin() ? 'admin.php' : (is_seller() ? 'seller.php' : 'index.php')));
        } catch (RuntimeException $exception) {
            error_log('Google sign-in failed: ' . $exception->getMessage());
            flash($exception->getMessage(), 'error');
            redirect(app_route_url($returnPage));
        }
    }

    private function service(): GoogleAuthService
    {
        return new GoogleAuthService(
            new UserRepository(db()),
            (array) config('google', [])
        );
    }
}
