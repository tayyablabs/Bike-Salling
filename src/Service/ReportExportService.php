<?php

declare(strict_types=1);

namespace BikeBazaar\Service;

use BikeBazaar\Repository\ReportRepository;

final class ReportExportService
{
    private ReportRepository $reports;

    public function __construct(ReportRepository $reports)
    {
        $this->reports = $reports;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function reports(): array
    {
        return $this->reports->allForExport();
    }

    /**
     * @param array<string, mixed> $report
     * @return list<string>
     */
    public function csvRow(array $report): array
    {
        $values = [
            $report['id'] ?? '',
            $report['created_at'] ?? '',
            $report['reporter_name'] ?? 'deleted member',
            $report['reporter_email'] ?? '',
            $report['reported_name'] ?? '',
            $report['reported_email'] ?? '',
            $report['reported_role'] ?? '',
            $report['category'] ?? '',
            $report['status'] ?? '',
            $report['bike_title'] ?? '',
            $report['order_number'] ?? '',
            $report['details'] ?? '',
            $report['admin_note'] ?? '',
            $report['handler_name'] ?? '',
        ];

        return array_map([$this, 'spreadsheetSafeValue'], $values);
    }

    private function spreadsheetSafeValue(mixed $value): string
    {
        $value = (string) $value;

        return preg_match('/^[\x00-\x20]*[=+\-@]/', $value) === 1
            ? "'" . $value
            : $value;
    }
}
