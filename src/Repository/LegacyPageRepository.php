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
            '/login.php' => 'login.php',
            '/login' => 'login.php',
            '/logout.php' => 'logout.php',
            '/notifications.php' => 'notifications.php',
            '/orders.php' => 'orders.php',
            '/payment.php' => 'payment.php',
            '/privacy-policy.php' => 'privacy-policy.php',
            '/refund-policy.php' => 'refund-policy.php',
            '/report.php' => 'report.php',
            '/sell.php' => 'sell.php',
            '/seller.php' => 'seller.php',
            '/seller-profile.php' => 'seller-profile.php',
            '/signup.php' => 'signup.php',
            '/signup' => 'signup.php',
            '/terms-conditions.php' => 'terms-conditions.php',
        ];

        return $pages[$path] ?? null;
    }
}
