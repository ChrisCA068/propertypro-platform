<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Centralized CSV export service with export-boundary formula-injection neutralization
 * and chunked/lazy streaming. Never mutates stored database values.
 */
class CsvExportService
{
    public function sanitizeCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        $str = (string) $value;
        if ($str === '') {
            return '';
        }

        if (preg_match('/^[\t\r ]*[=+\-@]|^[\t\r]/', $str) === 1) {
            return "'" . $str;
        }

        return $str;
    }

    /**
     * @param array<int, string> $headers
     * @param callable(object): array<int, mixed> $rowMapper
     */
    public function streamQuery(
        Builder $query,
        string $filename,
        array $headers,
        callable $rowMapper,
        int $chunkSize = 200,
    ): StreamedResponse {
        return response()->streamDownload(function () use ($query, $headers, $rowMapper, $chunkSize): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            try {
                fputcsv($handle, array_map($this->sanitizeCell(...), $headers), ',', '"', '');

                foreach ($query->lazy($chunkSize) as $record) {
                    $rawRow = $rowMapper($record);
                    $sanitizedRow = array_map($this->sanitizeCell(...), $rawRow);
                    fputcsv($handle, $sanitizedRow, ',', '"', '');
                }
            } finally {
                fclose($handle);
            }
        }, $filename, [
            'Content-Type'           => 'text/csv; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
