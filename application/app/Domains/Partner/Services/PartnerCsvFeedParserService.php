<?php

namespace App\Domains\Partner\Services;

use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use JsonException;

/**
 * Isolated, RFC-compliant CSV parser for partner listing feeds.
 * Converts bounded UTF-8 CSV uploads into allowlisted item arrays for PartnerListingFeedIngestionService.
 */
class PartnerCsvFeedParserService
{
    private const ALLOWED_HEADERS = [
        'external_listing_id',
        'title',
        'property_type',
        'investment_model',
        'currency',
        'price_total',
        'min_investment_amount',
        'location_address',
        'location_city',
        'location_state',
        'location_country',
        'country_id',
        'state_id',
        'lga_id',
        'locality_id',
        'district_id',
        'description',
        'features',
    ];

    private const NULLABLE_FIELDS = [
        'min_investment_amount',
        'location_country',
        'country_id',
        'state_id',
        'lga_id',
        'locality_id',
        'district_id',
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public function parseUploadedFile(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        if ($path === false || ! is_readable($path)) {
            throw new InvalidArgumentException('Uploaded CSV file could not be read.');
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new InvalidArgumentException('Uploaded CSV file could not be read.');
        }

        return $this->parseString($raw);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function parseString(string $raw): array
    {
        if ($raw === '' || str_contains($raw, "\0")) {
            throw new InvalidArgumentException('Uploaded file must be a non-empty, valid UTF-8 CSV.');
        }

        if (! mb_check_encoding($raw, 'UTF-8')) {
            throw new InvalidArgumentException('Uploaded CSV file must be valid UTF-8 encoded.');
        }

        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }

        $stream = fopen('php://temp', 'r+b');
        if ($stream === false) {
            throw new InvalidArgumentException('Unable to initialize CSV parser stream.');
        }

        try {
            fwrite($stream, $raw);
            rewind($stream);

            $headers = $this->readHeaderRow($stream);
            $items = [];
            $rowNumber = 1;

            while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                $rowNumber++;

                if ($this->isBlankRow($row)) {
                    continue;
                }

                if (count($row) !== count($headers)) {
                    throw new InvalidArgumentException("CSV row {$rowNumber} column count does not match header count.");
                }

                if (count($items) >= PartnerListingFeedIngestionService::MAX_BATCH_SIZE) {
                    throw new InvalidArgumentException(
                        'CSV file exceeds maximum allowed batch size of ' . PartnerListingFeedIngestionService::MAX_BATCH_SIZE . ' rows.'
                    );
                }

                $item = [];
                foreach ($headers as $idx => $header) {
                    $item[$header] = $this->normalizeCell($header, (string) $row[$idx]);
                }

                $items[] = $item;
            }

            if ($items === []) {
                throw new InvalidArgumentException('CSV file must contain at least one non-empty data row.');
            }

            return $items;
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param resource $stream
     * @return array<int, string>
     */
    private function readHeaderRow($stream): array
    {
        $rawHeaders = null;
        while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            if (! $this->isBlankRow($row)) {
                $rawHeaders = $row;
                break;
            }
        }

        if ($rawHeaders === null) {
            throw new InvalidArgumentException('CSV file is missing a header row.');
        }

        $headers = [];
        $seen = [];

        foreach ($rawHeaders as $rawHeader) {
            $normalized = trim(strtolower((string) $rawHeader));
            if ($normalized === '') {
                throw new InvalidArgumentException('CSV header columns must not be empty.');
            }

            if (isset($seen[$normalized])) {
                throw new InvalidArgumentException("Duplicate CSV header column [{$normalized}] is not allowed.");
            }

            if (! in_array($normalized, self::ALLOWED_HEADERS, true)) {
                throw new InvalidArgumentException("Unsupported or disallowed CSV header column [{$normalized}].");
            }

            $seen[$normalized] = true;
            $headers[] = $normalized;
        }

        if (! isset($seen['external_listing_id'])) {
            throw new InvalidArgumentException('CSV header must include external_listing_id.');
        }

        return $headers;
    }

    /**
     * @param array<int, string|null> $row
     */
    private function isBlankRow(array $row): bool
    {
        if ($row === [null]) {
            return true;
        }

        foreach ($row as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    private function normalizeCell(string $header, string $value): mixed
    {
        $trimmed = trim($value);

        if ($header === 'features') {
            return $this->parseFeatures($trimmed);
        }

        if (in_array($header, self::NULLABLE_FIELDS, true) && $trimmed === '') {
            return null;
        }

        return $trimmed;
    }

    /**
     * @return array<int, string>|null
     */
    private function parseFeatures(string $trimmed): ?array
    {
        if ($trimmed === '') {
            return null;
        }

        if (str_starts_with($trimmed, '{')) {
            throw new InvalidArgumentException('CSV features JSON objects are not supported; provide a JSON array of strings or pipe-delimited list.');
        }

        if (str_starts_with($trimmed, '[')) {
            try {
                $decoded = json_decode($trimmed, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new InvalidArgumentException('CSV features column contains malformed JSON.');
            }

            if (! is_array($decoded) || ! array_is_list($decoded)) {
                throw new InvalidArgumentException('CSV features JSON must be an array list of strings.');
            }

            $result = [];
            foreach ($decoded as $element) {
                if (! is_string($element)) {
                    throw new InvalidArgumentException('CSV features JSON array elements must be strings.');
                }
                $clean = trim($element);
                if ($clean !== '') {
                    $result[] = $clean;
                }
            }

            return $result;
        }

        return array_values(array_filter(
            array_map('trim', explode('|', $trimmed)),
            static fn (string $v): bool => $v !== ''
        ));
    }
}
