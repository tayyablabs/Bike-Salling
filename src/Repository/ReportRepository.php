<?php

declare(strict_types=1);

namespace BikeBazaar\Repository;

use PDO;

final class ReportRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allForExport(): array
    {
        return $this->pdo->query(
            "SELECT r.id, r.created_at, r.category, r.status, r.details, r.admin_note,
                    reporter.full_name AS reporter_name, reporter.email AS reporter_email,
                    reported.full_name AS reported_name, reported.email AS reported_email,
                    reported.role AS reported_role, b.title AS bike_title,
                    o.order_number, handler.full_name AS handler_name
             FROM bb_reports r
             LEFT JOIN bb_users reporter ON reporter.id = r.reporter_id
             INNER JOIN bb_users reported ON reported.id = r.reported_user_id
             LEFT JOIN bb_bikes b ON b.id = r.bike_id
             LEFT JOIN bb_orders o ON o.id = r.order_id
             LEFT JOIN bb_users handler ON handler.id = r.handled_by
             ORDER BY r.created_at DESC, r.id DESC"
        )->fetchAll();
    }
}
