<?php

declare(strict_types=1);

namespace BikeBazaar\Controller;

use BikeBazaar\Repository\LegacyPageRepository;

final class FrontController
{
    public function run(): void
    {
        if (isset($_GET['route']) && is_string($_GET['route']) && $_GET['route'] !== '') {
            $path = '/' . ltrim(rawurldecode($_GET['route']), '/');
        } else {
            $path = rawurldecode((string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/'));
        }
        $scriptDirectory = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php')));
        $scriptDirectory = rtrim($scriptDirectory, '/.');

        if ($scriptDirectory !== '' && str_starts_with($path, $scriptDirectory . '/')) {
            $path = substr($path, strlen($scriptDirectory));
        } elseif ($scriptDirectory !== '' && $path === $scriptDirectory) {
            $path = '/';
        }

        if (
            str_contains($path, "\0")
            || str_contains($path, '\\')
            || preg_match('#(?:^|/)\.\.(?:/|$)#', $path)
        ) {
            $this->notFound();
            return;
        }

        $path = '/' . ltrim($path, '/');

        if ($path === '/auth/google') {
            (new GoogleAuthController())->start();
            return;
        }

        if ($path === '/auth/google/callback') {
            (new GoogleAuthController())->callback();
            return;
        }

        if ($path === '/admin/reports/export') {
            (new ReportExportController())->export();
            return;
        }

        if ($path === '/dashboard/export') {
            (new DashboardExportController())->export();
            return;
        }

        $page = (new LegacyPageRepository())->find($path);
        if ($page === null) {
            $this->notFound();
            return;
        }

        (new LegacyPageController())->show($page);
    }

    private function notFound(): void
    {
        http_response_code(404);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Page not found.';
    }
}
