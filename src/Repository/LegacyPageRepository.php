<?php

declare(strict_types=1);

namespace BikeBazaar\Repository;

final class LegacyPageRepository
{
    /**
     * Resolve only public application pages; internal scripts are never routed.
     */
    public function find(string $path): ?string
    {
        $pages = [
            '/' => 'index.php',
            '/index.php' => 'index.php',
            '/admin.php' => 'admin.php',
            '/admin-seller.php' => 'admin-seller.php',
            '/bid.php' => 'bid.php',
            '/bids.php' => 'bids.php',
            '/bike.php' => 'bike.php',
            '/cart.php' => 'cart.php',
            '/checkout.php' => 'checkout.php',
            '/edit-listing.php' => 'edit-listing.php',
            '/forgot-password.php' => 'forgot-password.php',
            '/forgot-password' => 'forgot-password.php',
            '/login.php' => 'login.php',
            '/login' => 'login.php',
            '/logout.php' => 'logout.php',
            '/notifications.php' => 'notifications.php',
            '/orders.php' => 'orders.php',
            '/payment.php' => 'payment.php',
            '/payment-cancel.php' => 'payment-cancel.php',
            '/payment-return.php' => 'payment-return.php',
            '/privacy-policy.php' => 'privacy-policy.php',
            '/receipt.php' => 'receipt.php',
            '/refund-policy.php' => 'refund-policy.php',
            '/report.php' => 'report.php',
            '/reset-password.php' => 'reset-password.php',
            '/reset-password' => 'reset-password.php',
            '/sell.php' => 'sell.php',
            '/seller.php' => 'seller.php',
            '/seller-profile.php' => 'seller-profile.php',
            '/signup.php' => 'signup.php',
            '/signup' => 'signup.php',
            '/terms-conditions.php' => 'terms-conditions.php',
            '/verify-email.php' => 'verify-email.php',
            '/verify-email' => 'verify-email.php',
        ];

        return $pages[$path] ?? null;
    }
}
