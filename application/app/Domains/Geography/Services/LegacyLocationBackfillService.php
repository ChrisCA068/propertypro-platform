<?php

namespace App\Domains\Geography\Services;

use App\Domains\Geography\Models\Country;
use App\Domains\Geography\Models\Locality;
use App\Domains\Geography\Models\State;
use App\Domains\Property\Models\Estate;
use App\Domains\Property\Models\Property;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Safely backfills nullable geographic foreign keys on Estate and Property records
 * from legacy free-text columns without guessing ambiguous locations or inferring LGAs.
 */
class LegacyLocationBackfillService
{
    private const GEO_COLUMNS = ['country_id', 'state_id', 'lga_id', 'locality_id', 'district_id'];

    private const COUNTRY_ALIASES = [
        'ng'  => 'nigeria',
        'nga' => 'nigeria',
    ];

    private const STATE_ALIASES = [
        'abuja'                    => 'fct',
        'fct abuja'                => 'fct',
        'federal capital territory'=> 'fct',
    ];

    public function __construct(
        private readonly GeographyConsistencyValidator $validator,
    ) {}

    /**
     * @return array{
     *     dry_run: bool,
     *     estates: array<string, mixed>,
     *     properties: array<string, mixed>,
     * }
     */
    public function run(bool $dryRun = false): array
    {
        $countries = Country::all(['id', 'name', 'iso_code']);
        $states = State::all(['id', 'country_id', 'name', 'code']);
        $localities = Locality::all(['id', 'state_id', 'name', 'code']);

        $process = function () use ($dryRun, $countries, $states, $localities): array {
            $estateSummary = $this->backfillModel(
                Estate::class,
                'country',
                'state',
                'city',
                $dryRun,
                $countries,
                $states,
                $localities
            );

            $propertySummary = $this->backfillModel(
                Property::class,
                'location_country',
                'location_state',
                'location_city',
                $dryRun,
                $countries,
                $states,
                $localities
            );

            return [
                'dry_run'    => $dryRun,
                'estates'    => $estateSummary,
                'properties' => $propertySummary,
            ];
        };

        if ($dryRun) {
            return $process();
        }

        return DB::transaction($process);
    }

    /**
     * @param class-string<Model> $modelClass
     */
    private function backfillModel(
        string $modelClass,
        string $countryCol,
        string $stateCol,
        string $cityCol,
        bool $dryRun,
        $countries,
        $states,
        $localities,
    ): array {
        $summary = [
            'scanned'          => 0,
            'updated'          => 0,
            'skipped_existing' => 0,
            'unmatched'        => 0,
            'ambiguous'        => 0,
            'issues'           => [],
        ];

        $modelClass::query()->orderBy('id')->chunkById(100, function ($records) use (
            &$summary,
            $countryCol,
            $stateCol,
            $cityCol,
            $dryRun,
            $countries,
            $states,
            $localities
        ) {
            foreach ($records as $record) {
                $summary['scanned']++;

                if ($this->hasExistingGeography($record)) {
                    $summary['skipped_existing']++;
                    continue;
                }

                $countryResult = $this->resolveCountry($record->{$countryCol}, $countries);
                if ($countryResult['status'] !== 'matched') {
                    $summary[$countryResult['status']]++;
                    $summary['issues'][] = [
                        'id'     => $record->id,
                        'reason' => "country:{$countryResult['status']}",
                        'value'  => $record->{$countryCol},
                    ];
                    continue;
                }
                $countryId = $countryResult['id'];

                $stateResult = $this->resolveState($record->{$stateCol}, $countryId, $states);
                if ($stateResult['status'] !== 'matched') {
                    $summary[$stateResult['status']]++;
                    $summary['issues'][] = [
                        'id'     => $record->id,
                        'reason' => "state:{$stateResult['status']}",
                        'value'  => $record->{$stateCol},
                    ];
                    continue;
                }
                $stateId = $stateResult['id'];

                $localityId = null;
                $rawCity = $this->normalize((string) ($record->{$cityCol} ?? ''));
                if ($rawCity !== '') {
                    $locResult = $this->resolveLocality($rawCity, $stateId, $localities);
                    if ($locResult['status'] === 'ambiguous') {
                        $summary['ambiguous']++;
                        $summary['issues'][] = [
                            'id'     => $record->id,
                            'reason' => 'locality:ambiguous',
                            'value'  => $record->{$cityCol},
                        ];
                        continue;
                    }
                    if ($locResult['status'] === 'unmatched') {
                        $summary['unmatched']++;
                        $summary['issues'][] = [
                            'id'     => $record->id,
                            'reason' => 'locality:unmatched',
                            'value'  => $record->{$cityCol},
                        ];
                        continue;
                    }
                    $localityId = $locResult['id'];
                }

                $geoPayload = [
                    'country_id'  => $countryId,
                    'state_id'    => $stateId,
                    'lga_id'      => null, // Never infer LGA from locality_lga
                    'locality_id' => $localityId,
                    'district_id' => null,
                ];

                $this->validator->validate($geoPayload);

                if (! $dryRun) {
                    $record->forceFill($geoPayload)->save();
                }

                $summary['updated']++;
            }
        });

        return $summary;
    }

    private function hasExistingGeography(Model $record): bool
    {
        foreach (self::GEO_COLUMNS as $col) {
            if ($record->{$col} !== null) {
                return true;
            }
        }

        return false;
    }

    private function resolveCountry(?string $raw, $countries): array
    {
        $norm = $this->normalize((string) $raw);
        if ($norm === '') {
            return ['status' => 'unmatched', 'id' => null];
        }
        $norm = self::COUNTRY_ALIASES[$norm] ?? $norm;

        $matches = $countries->filter(function (Country $c) use ($norm) {
            return $this->normalize($c->name) === $norm
                || $this->normalize($c->iso_code) === $norm;
        })->values();

        return $this->singleOrIssue($matches);
    }

    private function resolveState(?string $raw, int $countryId, $states): array
    {
        $norm = $this->normalize((string) $raw);
        if ($norm === '') {
            return ['status' => 'unmatched', 'id' => null];
        }
        $norm = self::STATE_ALIASES[$norm] ?? $norm;

        $matches = $states->filter(function (State $s) use ($norm, $countryId) {
            if ((int) $s->country_id !== $countryId) {
                return false;
            }

            return $this->normalize($s->name) === $norm
                || ($s->code !== null && $this->normalize($s->code) === $norm);
        })->values();

        return $this->singleOrIssue($matches);
    }

    private function resolveLocality(string $normCity, int $stateId, $localities): array
    {
        $matches = $localities->filter(function (Locality $l) use ($normCity, $stateId) {
            if ((int) $l->state_id !== $stateId) {
                return false;
            }

            return $this->normalize($l->name) === $normCity
                || ($l->code !== null && $this->normalize($l->code) === $normCity);
        })->values();

        return $this->singleOrIssue($matches);
    }

    private function singleOrIssue($matches): array
    {
        if ($matches->count() === 1) {
            return ['status' => 'matched', 'id' => (int) $matches->first()->id];
        }

        if ($matches->count() > 1) {
            return ['status' => 'ambiguous', 'id' => null];
        }

        return ['status' => 'unmatched', 'id' => null];
    }

    private function normalize(string $value): string
    {
        $collapsed = preg_replace('/\s+/', ' ', trim($value));

        return mb_strtolower((string) $collapsed, 'UTF-8');
    }
}
