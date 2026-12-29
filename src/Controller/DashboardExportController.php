<?php

declare(strict_types=1);

namespace BikeBazaar\Controller;

/** Authenticated CSV and print exports for dashboard data. */
final class DashboardExportController
{
    public function export(): void
    {
        require_login();
        $role = current_user_role();
        $admin = $role === 'admin';
        if (!$admin && !in_array($role, ['seller', 'both'], true)) {
            http_response_code(403);
            exit('Seller or admin access required.');
        }

        $kind = (string) ($_GET['kind'] ?? '');
        $format = (string) ($_GET['format'] ?? 'csv');
        if (!in_array($format, ['csv', 'print'], true)) {
            http_response_code(400);
            exit('Choose csv or print as the format.');
        }
        $pdo = db();
        $sellerId = (int) current_user_id();
        $queries = [
            'seller_listings' => [false, 'Seller listings', "SELECT title, listing_type, brand, model, model_year, city, price, status, created_at FROM bb_bikes WHERE seller_id = ? ORDER BY created_at DESC", [$sellerId]],
            'seller_orders' => [false, 'Seller orders and payouts', "SELECT o.order_number, b.title AS bike, buyer.full_name AS buyer, o.status, p.status AS payment_status, o.payout_status, o.amount, o.commission_amount, o.seller_payout, o.created_at FROM bb_orders o JOIN bb_bikes b ON b.id=o.bike_id JOIN bb_users buyer ON buyer.id=o.buyer_id LEFT JOIN bb_payments p ON p.order_id=o.id WHERE o.seller_id = ? ORDER BY o.created_at DESC", [$sellerId]],
            'seller_finance' => [false, 'Seller finance report', "SELECT o.order_number, b.title AS bike, o.status, o.amount AS gross, o.commission_amount AS commission, o.seller_payout AS seller_net, o.payout_status, o.created_at FROM bb_orders o JOIN bb_bikes b ON b.id=o.bike_id WHERE o.seller_id = ? AND o.status <> 'cancelled' ORDER BY o.created_at DESC", [$sellerId]],
            'seller_feedback' => [false, 'Feedback received', "SELECT reviewer.full_name AS reviewer, f.rating, f.comment, f.created_at FROM bb_feedback f JOIN bb_users reviewer ON reviewer.id=f.reviewer_id WHERE f.seller_id = ? AND f.status = 'visible' ORDER BY f.created_at DESC", [$sellerId]],
            'admin_sellers' => [true, 'Seller accounts', "SELECT full_name, email, phone, verification_status, trust_status, status, created_at FROM bb_users WHERE role IN ('seller','both') ORDER BY created_at DESC", []],
            'admin_buyers' => [true, 'Buyer accounts', "SELECT full_name, email, phone, trust_status, status, created_at FROM bb_users WHERE role IN ('buyer','both') ORDER BY created_at DESC", []],
            'admin_listings' => [true, 'Marketplace listings', "SELECT b.title, u.full_name AS seller, b.listing_type, b.brand, b.model, b.model_year, b.city, b.price, b.status, b.created_at FROM bb_bikes b JOIN bb_users u ON u.id=b.seller_id ORDER BY b.created_at DESC", []],
            'admin_orders' => [true, 'Orders and settlements', "SELECT o.order_number, b.title AS bike, buyer.full_name AS buyer, seller.full_name AS seller, o.status, p.status AS payment_status, o.payout_status, o.amount, o.commission_amount, o.seller_payout, o.created_at FROM bb_orders o JOIN bb_bikes b ON b.id=o.bike_id JOIN bb_users buyer ON buyer.id=o.buyer_id JOIN bb_users seller ON seller.id=b.seller_id LEFT JOIN bb_payments p ON p.order_id=o.id ORDER BY o.created_at DESC", []],
            'admin_feedback' => [true, 'Seller feedback', "SELECT seller.full_name AS seller, reviewer.full_name AS reviewer, f.rating, f.comment, f.status, f.created_at FROM bb_feedback f JOIN bb_users seller ON seller.id=f.seller_id JOIN bb_users reviewer ON reviewer.id=f.reviewer_id ORDER BY f.created_at DESC", []],
            'admin_activity' => [true, 'Admin activity log', "SELECT u.full_name AS administrator, a.action, a.target_type, a.target_id, a.details, a.created_at FROM bb_admin_activity a LEFT JOIN bb_users u ON u.id=a.admin_id ORDER BY a.created_at DESC", []],
        ];
        if (!isset($queries[$kind]) || ($queries[$kind][0] && !$admin) || (!$queries[$kind][0] && $admin)) {
            http_response_code(403);
            exit('This export is not available for your account.');
        }
        [, $title, $sql, $params] = $queries[$kind];
        $statement = $pdo->prepare($sql);
        $statement->execute($params);
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        $filename = 'bike-bazaar-' . str_replace('_', '-', $kind) . '-' . date('Y-m-d');
        header('Cache-Control: no-store, private');
        if ($format === 'csv') {
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            if ($rows) {
                fputcsv($out, array_keys($rows[0]));
                foreach ($rows as $row) {
                    fputcsv($out, array_map(static function ($value): string {
                        $value = (string) ($value ?? '');
                        return preg_match('/^[\x00-\x20]*[=+\-@]/', $value) ? "'" . $value : $value;
                    }, array_values($row)));
                }
            } else {
                $headers = [];
                for ($index = 0; $index < $statement->columnCount(); $index++) {
                    $column = $statement->getColumnMeta($index);
                    $headers[] = $column['name'] ?? 'Column ' . ($index + 1);
                }
                fputcsv($out, $headers);
            }
            fclose($out);
            return;
        }
        header('Content-Type: text/html; charset=UTF-8');
        $escape = static fn ($value): string => e((string) ($value ?? ''));
        ?>
        <!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= $escape($title) ?></title>
        <link rel="icon" type="image/png" href="<?= $escape(asset_url('assets/images/logo.png')) ?>">
        <style>body{font:14px/1.45 Arial,sans-serif;color:#222;margin:24px}h1{font-size:22px}.toolbar{margin:0 0 16px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #aaa;padding:7px;text-align:left;vertical-align:top}th{background:#eee} @media print{.toolbar{display:none}body{margin:0}tr{break-inside:avoid}}</style></head><body>
        <div class="toolbar"><button type="button" data-print-report>Print / Save as PDF</button></div><h1><?= $escape($title) ?></h1><p>Generated <?= $escape(date('Y-m-d H:i T')) ?> · <?= count($rows) ?> record(s)</p>
        <script src="<?= $escape(asset_url('assets/js/print-report.js')) ?>" defer></script>
        <table><thead><tr><?php foreach (($rows ? array_keys($rows[0]) : ['No records']) as $heading): ?><th><?= $escape($heading) ?></th><?php endforeach; ?></tr></thead><tbody>
        <?php foreach ($rows as $row): ?><tr><?php foreach ($row as $value): ?><td><?= nl2br($escape($value)) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
        </tbody></table></body></html><?php
    }
}
