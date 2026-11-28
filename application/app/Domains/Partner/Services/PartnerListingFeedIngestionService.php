<?php

namespace App\Domains\Partner\Services;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Financial\Exceptions\CurrencyMismatchException;
use App\Domains\Geography\Exceptions\InvalidGeographyHierarchyException;
use App\Domains\Geography\Services\GeographyConsistencyValidator;
use App\Domains\Partner\Enums\FeedStatus;
use App\Domains\Partner\Enums\ImportItemStatus;
use App\Domains\Partner\Enums\PartnerVerificationStatus;
use App\Domains\Partner\Models\PartnerListingFeed;
use App\Domains\Partner\Models\PartnerListingImport;
use App\Domains\Property\Actions\CreatePropertyAction;
use App\Domains\Property\Actions\UpdatePropertyAction;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Exceptions\PlotInventoryException;
use App\Domains\Property\Models\Property;
use App\Models\User;
use App\Notifications\PlatformAlertNotification;
use App\Support\SafeNotificationDispatcher;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * Sandboxed partner listing-feed ingestion pipeline.
 * Forces newly imported listings into DRAFT and protects reviewed/published listings.
 */
class PartnerListingFeedIngestionService
{
    public const MAX_BATCH_SIZE = 100;
    public const MAX_DESCRIPTION_LENGTH = 10000;
    public const MAX_FEATURES_COUNT = 50;
    public const MAX_FEATURES_BYTES = 8192;

    private const ALLOWED_FIELDS = [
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

    public function __construct(
        private readonly CreatePropertyAction $createPropertyAction,
        private readonly UpdatePropertyAction $updatePropertyAction,
        private readonly GeographyConsistencyValidator $geographyValidator,
    ) {}

    /**
     * @param array<int, array<string, mixed>> $items
     * @return array<string, int>
     */
    public function ingest(PartnerListingFeed $feed, array $items, User $actor): array
    {
        $partner = $feed->partner()->firstOrFail();

        if ($partner->verification_status !== PartnerVerificationStatus::VERIFIED) {
            throw new InvalidArgumentException('Only verified partners may ingest listing feeds.');
        }

        if ($feed->status !== FeedStatus::ACTIVE) {
            throw new InvalidArgumentException('Only active listing feeds may be ingested.');
        }

        if (count($items) > self::MAX_BATCH_SIZE) {
            throw new InvalidArgumentException('Feed batch exceeds maximum allowed size of ' . self::MAX_BATCH_SIZE . ' items.');
        }

        $summary = [
            'imported'          => 0,
            'updated'           => 0,
            'skipped_unchanged' => 0,
            'rejected'          => 0,
        ];

        foreach ($items as $rawItem) {
            $itemResult = $this->processItem($feed, is_array($rawItem) ? $rawItem : [], $actor);
            $summary[$itemResult->value]++;
        }

        $feed->update(['last_ingested_at' => now()]);

        AuditLog::create([
            'actor_id'    => $actor->id,
            'action'      => 'partner.feed.ingested',
            'entity_type' => PartnerListingFeed::class,
            'entity_id'   => $feed->id,
            'old_values'  => null,
            'new_values'  => $summary,
            'ip_address'  => request()->ip(),
            'user_agent'  => request()->userAgent(),
            'created_at'  => now(),
        ]);

        return $summary;
    }

    private function processItem(PartnerListingFeed $feed, array $rawItem, User $actor): ImportItemStatus
    {
        // Strict allowlist: never trust property_id, partner_id, status, clearance, or published_at.
        $allowlisted = array_intersect_key($rawItem, array_flip(self::ALLOWED_FIELDS));

        try {
            $validated = Validator::make($allowlisted, [
                'external_listing_id'   => ['required', 'string', 'max:120'],
                'title'                 => ['required', 'string', 'max:255'],
                'property_type'         => ['required', Rule::enum(PropertyType::class)],
                'investment_model'      => ['required', Rule::enum(InvestmentModel::class)],
                'currency'              => ['required', 'string', 'in:NGN'],
                'price_total'           => ['required', 'numeric', 'min:0.01'],
                'min_investment_amount' => ['nullable', 'numeric', 'min:0.01'],
                'location_address'      => ['required', 'string', 'max:255'],
                'location_city'         => ['required', 'string', 'max:100'],
                'location_state'        => ['required', 'string', 'max:100'],
                'location_country'      => ['nullable', 'string', 'max:100'],
                'country_id'            => ['nullable', 'integer', 'exists:countries,id'],
                'state_id'              => ['nullable', 'integer', 'exists:states,id'],
                'lga_id'                => ['nullable', 'integer', 'exists:lgas,id'],
                'locality_id'           => ['nullable', 'integer', 'exists:localities,id'],
                'district_id'           => ['nullable', 'integer', 'exists:districts,id'],
                'description'           => ['required', 'string', 'max:' . self::MAX_DESCRIPTION_LENGTH],
                'features'              => [
                    'nullable',
                    'array',
                    'max:' . self::MAX_FEATURES_COUNT,
                    function (string $attribute, mixed $value, \Closure $fail): void {
                        if (! is_array($value)) {
                            return;
                        }
                        try {
                            $encoded = json_encode($value, JSON_THROW_ON_ERROR);
                        } catch (\JsonException) {
                            $fail('The features payload must be valid JSON-serializable data.');
                            return;
                        }
                        if (strlen($encoded) > self::MAX_FEATURES_BYTES) {
                            $fail('The features payload exceeds the maximum allowed size of ' . self::MAX_FEATURES_BYTES . ' bytes.');
                        }
                    },
                ],
            ])->validate();

            $geoIds = [];
            foreach (['country_id', 'state_id', 'lga_id', 'locality_id', 'district_id'] as $geoKey) {
                $val = $validated[$geoKey] ?? null;
                $geoIds[$geoKey] = ($val !== null && $val !== '') ? (int) $val : null;
                $validated[$geoKey] = $geoIds[$geoKey];
            }
            $this->geographyValidator->validate($geoIds);
        } catch (ValidationException $e) {
            return $this->recordRejection($feed, $allowlisted, $e->validator->errors()->first());
        } catch (InvalidGeographyHierarchyException $e) {
            return $this->recordRejection($feed, $allowlisted, $e->getMessage());
        }

        $externalId = trim((string) $validated['external_listing_id']);
        $normalizedForHash = $validated;
        ksort($normalizedForHash);
        $payloadHash = hash('sha256', (string) json_encode($normalizedForHash, JSON_THROW_ON_ERROR));

        $propertyData = [
            ...$validated,
            'location_country' => $validated['location_country'] ?? 'Nigeria',
            'status'           => PropertyStatus::DRAFT,
        ];
        unset($propertyData['external_listing_id']);

        try {
            return $this->executeItemTransaction($feed, $externalId, $payloadHash, $propertyData, $allowlisted, $actor);
        } catch (InvalidGeographyHierarchyException|CurrencyMismatchException|PlotInventoryException $e) {
            return $this->recordRejection($feed, $allowlisted, $e->getMessage(), $externalId, $payloadHash);
        } catch (QueryException $e) {
            if ($this->isDuplicateImportConflict($e) && PartnerListingImport::where('partner_id', $feed->partner_id)->where('external_listing_id', $externalId)->exists()) {
                try {
                    return $this->executeItemTransaction($feed, $externalId, $payloadHash, $propertyData, $allowlisted, $actor);
                } catch (InvalidGeographyHierarchyException|CurrencyMismatchException|PlotInventoryException $retryEx) {
                    return $this->recordRejection($feed, $allowlisted, $retryEx->getMessage(), $externalId, $payloadHash);
                } catch (QueryException) {
                    return $this->recordRejection($feed, $allowlisted, 'Concurrent or conflicting import detected for external listing ID.', $externalId, $payloadHash);
                } catch (Throwable) {
                    return $this->recordRejection($feed, $allowlisted, 'Listing item could not be imported due to an internal validation failure.', $externalId, $payloadHash);
                }
            }

            return $this->recordRejection($feed, $allowlisted, 'Listing item could not be imported due to a database constraint failure.', $externalId, $payloadHash);
        } catch (Throwable) {
            return $this->recordRejection($feed, $allowlisted, 'Listing item could not be imported due to an internal validation failure.', $externalId, $payloadHash);
        }
    }

    private function executeItemTransaction(
        PartnerListingFeed $feed,
        string $externalId,
        string $payloadHash,
        array $propertyData,
        array $allowlisted,
        User $actor,
    ): ImportItemStatus {
        return DB::transaction(function () use ($feed, $externalId, $payloadHash, $propertyData, $allowlisted, $actor): ImportItemStatus {
            $existing = PartnerListingImport::where('partner_id', $feed->partner_id)
                ->where('external_listing_id', $externalId)
                ->lockForUpdate()
                ->first();

            if ($existing !== null && $existing->payload_hash === $payloadHash && $existing->property_id !== null) {
                $existing->update([
                    'partner_listing_feed_id' => $feed->id,
                    'status'                  => ImportItemStatus::SKIPPED_UNCHANGED,
                    'error_message'           => null,
                    'imported_at'             => now(),
                ]);

                return ImportItemStatus::SKIPPED_UNCHANGED;
            }

            if ($existing !== null && $existing->property_id !== null) {
                $property = Property::whereKey($existing->property_id)->lockForUpdate()->first();

                if ($property !== null && $property->status !== PropertyStatus::DRAFT) {
                    $existing->update([
                        'partner_listing_feed_id' => $feed->id,
                        'status'                  => ImportItemStatus::REJECTED,
                        'error_message'           => 'Imported property has progressed beyond draft and cannot be overwritten by feed ingestion.',
                        'raw_payload'             => $allowlisted,
                    ]);

                    app(SafeNotificationDispatcher::class)->sendToPermissionAdmins(
                        'manage_partners',
                        new PlatformAlertNotification(
                            title: 'Partner Feed Import Quarantined',
                            message: "Feed [{$feed->name}] quarantined an update for external listing {$externalId} because the property has progressed beyond draft.",
                            category: 'partner_feed',
                            actionUrl: route('admin.partners.feeds.imports', [$feed->partner_id, $feed->id]),
                            dedupKey: "feed:{$feed->id}:quarantine:{$externalId}:{$payloadHash}",
                            entityType: PartnerListingFeed::class,
                            entityId: $feed->id,
                        )
                    );

                    return ImportItemStatus::REJECTED;
                }

                if ($property !== null) {
                    $this->updatePropertyAction->execute($property, $propertyData);
                    $existing->update([
                        'partner_listing_feed_id' => $feed->id,
                        'payload_hash'            => $payloadHash,
                        'status'                  => ImportItemStatus::UPDATED,
                        'error_message'           => null,
                        'raw_payload'             => $allowlisted,
                        'imported_at'             => now(),
                    ]);

                    return ImportItemStatus::UPDATED;
                }
            }

            $createdProperty = $this->createPropertyAction->execute($propertyData, $actor);

            PartnerListingImport::updateOrCreate(
                [
                    'partner_id'          => $feed->partner_id,
                    'external_listing_id' => $externalId,
                ],
                [
                    'partner_listing_feed_id' => $feed->id,
                    'property_id'             => $createdProperty->id,
                    'payload_hash'            => $payloadHash,
                    'status'                  => ImportItemStatus::IMPORTED,
                    'error_message'           => null,
                    'raw_payload'             => $allowlisted,
                    'imported_at'             => now(),
                ]
            );

            return ImportItemStatus::IMPORTED;
        });
    }

    private function isDuplicateImportConflict(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        if ($sqlState !== '23000') {
            return false;
        }

        $driverCode = $e->errorInfo[1] ?? null;
        $message = $e->getMessage();

        if ($driverCode === 1062 && str_contains($message, 'uq_partner_listing_imports_partner_ext')) {
            return true;
        }

        if ($driverCode === 19 && str_contains($message, 'UNIQUE constraint failed: partner_listing_imports.partner_id, partner_listing_imports.external_listing_id')) {
            return true;
        }

        return false;
    }

    private function recordRejection(
        PartnerListingFeed $feed,
        array $allowlisted,
        string $safeMessage,
        ?string $externalId = null,
        ?string $payloadHash = null,
    ): ImportItemStatus {
        $ext = $externalId ?? trim((string) ($allowlisted['external_listing_id'] ?? ''));
        $hash = $payloadHash ?? hash('sha256', (string) json_encode($allowlisted));

        if ($ext !== '') {
            try {
                PartnerListingImport::updateOrCreate(
                    [
                        'partner_id'          => $feed->partner_id,
                        'external_listing_id' => substr($ext, 0, 120),
                    ],
                    [
                        'partner_listing_feed_id' => $feed->id,
                        'payload_hash'            => $hash,
                        'status'                  => ImportItemStatus::REJECTED,
                        'error_message'           => $safeMessage,
                        'raw_payload'             => $allowlisted,
                    ]
                );
            } catch (Throwable) {
                // Do not leak DB errors during rejection logging.
            }
        }

        return ImportItemStatus::REJECTED;
    }
}
