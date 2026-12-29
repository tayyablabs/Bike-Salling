<?php

declare(strict_types=1);

namespace BikeBazaar\Controller;

use BikeBazaar\Repository\ReportRepository;
use BikeBazaar\Service\ReportExportService;

final class ReportExportController
{
    public function export(): void
    {
        require_admin();

        $format = (string) ($_GET['format'] ?? 'csv');
        if (!in_array($format, ['csv', 'print'], true)) {
            http_response_code(400);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Choose csv or print as the report format.';
            return;
        }

        $service = new ReportExportService(new ReportRepository(db()));
        $reports = $service->reports();

        if ($format === 'csv') {
            $this->sendCsv($service, $reports);
            return;
        }

        $this->sendPrintableReport($reports);
    }

    /**
     * @param list<array<string, mixed>> $reports
     */
    private function sendCsv(ReportExportService $service, array $reports): void
    {
        $filename = 'bike-bazaar-reports-' . date('Y-m-d') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store, private');

        $output = fopen('php://output', 'wb');
        if ($output === false) {
            throw new \RuntimeException('Could not open the report download stream.');
        }

        fwrite($output, "\xEF\xBB\xBF");
        fputcsv($output, [
            'Report ID', 'Created At', 'Reporter', 'Reporter Email',
            'Reported Member', 'Reported Email', 'Role', 'Category',
            'Status', 'Bike', 'Order Number', 'Details', 'Admin Note', 'Handled By',
        ]);

        foreach ($reports as $report) {
            fputcsv($output, $service->csvRow($report));
        }

        fclose($output);
    }

    /**
     * @param list<array<string, mixed>> $reports
     */
    private function sendPrintableReport(array $reports): void
    {
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store, private');
        $escape = static fn (mixed $value): string => e($value);
        ?>
        <!doctype html>
        <html lang="en">
        <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>Bike Bazaar — Safety reports</title>
            <link rel="icon" type="image/png" href="<?= $escape(asset_url('assets/images/logo.png')) ?>">
            <style>
                body { color: #202124; font: 14px/1.45 Arial, sans-serif; margin: 2rem auto; max-width: 1100px; }
                h1 { margin-bottom: .25rem; }
                .meta { color: #555; margin-bottom: 1.5rem; }
                article { border: 1px solid #bbb; break-inside: avoid; margin: 0 0 1rem; padding: 1rem; }
                article h2 { font-size: 1rem; margin: 0 0 .5rem; }
                .toolbar { margin-bottom: 1.5rem; }
                @media print { body { margin: 0; max-width: none; } .toolbar { display: none; } article { border-color: #777; } }
            </style>
        </head>
        <body>
            <div class="toolbar"><button type="button" data-print-report>Print / Save as PDF</button></div>
            <script src="<?= $escape(asset_url('assets/js/print-report.js')) ?>" defer></script>
            <h1>Bike Bazaar safety reports</h1>
            <p class="meta">Generated <?= $escape(date('Y-m-d H:i T')) ?> · <?= count($reports) ?> report(s)</p>
            <?php foreach ($reports as $report): ?>
                <article>
                    <h2>Report #<?= (int) $report['id'] ?> — <?= $escape(humanize((string) $report['status'])) ?></h2>
                    <p>
                        <?= $escape(format_datetime((string) $report['created_at'])) ?> ·
                        <?= $escape(humanize((string) $report['category'])) ?> ·
                        Reporter: <?= $escape($report['reporter_name'] ?: 'Deleted member') ?> ·
                        Against: <?= $escape($report['reported_name']) ?>
                    </p>
                    <?php if (!empty($report['bike_title'])): ?><p>Bike: <?= $escape($report['bike_title']) ?></p><?php endif; ?>
                    <?php if (!empty($report['order_number'])): ?><p>Order: <?= $escape($report['order_number']) ?></p><?php endif; ?>
                    <p><?= nl2br($escape($report['details'])) ?></p>
                    <?php if (!empty($report['admin_note'])): ?><p><strong>Admin note:</strong> <?= nl2br($escape($report['admin_note'])) ?></p><?php endif; ?>
                </article>
            <?php endforeach; ?>
        </body>
        </html>
        <?php
    }
}
