<?php

namespace App\Domains\Property\Services;

use App\Domains\Geography\Models\Country;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PlotStatus;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Estate;
use App\Domains\Property\Models\Property;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class PropertyDiscoveryService
{
    /**
     * Search, filter, and sort property inventory across all Phase 3 marketplace facets.
     *
     * @param array<string, mixed> $filters
     * @param int $perPage
     * @return LengthAwarePaginator
     */
    public function search(array $filters = [], int $perPage = 12): LengthAwarePaginator
    {
        $query = Property::with([
            'media' => fn ($q) => $q->where('is_featured', true),
            'estate:id,uuid,name,slug,code,city,state',
        ])
            ->withCount([
                'plots as plots_total_count',
                'plots as plots_available_count' => fn (Builder $q) => $q->where('status', PlotStatus::AVAILABLE),
            ])
            ->when(! ($filters['include_all_statuses'] ?? false), function (Builder $q) {
                $q->where('status', PropertyStatus::ACTIVE);
            })
            ->when($filters['status'] ?? null, function (Builder $q, $status) {
                $q->where('status', $status);
            })
            ->when($filters['property_type'] ?? null, function (Builder $q, $type) {
                $q->where('property_type', $type);
            })
            ->when($filters['investment_model'] ?? null, function (Builder $q, $model) {
                $q->where('investment_model', $model);
            })
            ->when($filters['estate_id'] ?? null, function (Builder $q, $estateId) {
                $q->where('estate_id', $estateId);
            });

        foreach (['country_id', 'state_id', 'lga_id', 'locality_id', 'district_id'] as $geoColumn) {
            if (! empty($filters[$geoColumn])) {
                $query->where($geoColumn, (int) $filters[$geoColumn]);
            }
        }

        $query
            ->when($filters['state'] ?? null, function (Builder $q, $state) {
                $escaped = $this->escapeLike((string) $state);
                $q->where('location_state', 'like', "%{$escaped}%");
            })
            ->when($filters['city'] ?? null, function (Builder $q, $city) {
                $escaped = $this->escapeLike((string) $city);
                $q->where('location_city', 'like', "%{$escaped}%");
            })
            ->when($filters['location'] ?? null, function (Builder $q, $location) {
                $escaped = $this->escapeLike((string) $location);
                $q->where(function (Builder $sub) use ($escaped) {
                    $sub->where('location_address', 'like', "%{$escaped}%")
                        ->orWhere('location_city', 'like', "%{$escaped}%")
                        ->orWhere('location_state', 'like', "%{$escaped}%");
                });
            })
            ->when($filters['payment_method'] ?? null, function (Builder $q, $method) {
                if ($method === 'outright') {
                    $q->where('supports_outright', true);
                } elseif (in_array($method, ['instalment', 'instalments'], true)) {
                    $q->where('supports_instalments', true);
                }
            })
            ->when($filters['min_price'] ?? null, function (Builder $q, $min) {
                $q->where('min_investment_amount', '>=', (float) $min);
            })
            ->when($filters['max_price'] ?? null, function (Builder $q, $max) {
                $q->where('min_investment_amount', '<=', (float) $max);
            })
            ->when($filters['min_roi'] ?? null, function (Builder $q, $minRoi) {
                $q->where('expected_roi_percent', '>=', (float) $minRoi);
            })
            ->when($filters['duration'] ?? null, function (Builder $q, $duration) {
                $q->whereNotNull('projected_tenure_months')
                    ->where('projected_tenure_months', '<=', (int) $duration);
            })
            ->when($filters['min_size'] ?? null, function (Builder $q, $minSize) {
                $size = (float) $minSize;
                $q->where(function (Builder $sub) use ($size) {
                    $sub->where('land_size_sqm', '>=', $size)
                        ->orWhere('unit_size_sqm', '>=', $size);
                });
            })
            ->when($filters['title_status'] ?? null, function (Builder $q, $titleStatus) {
                $escaped = $this->escapeLike((string) $titleStatus);
                $q->where(function (Builder $sub) use ($titleStatus, $escaped) {
                    $sub->where('legal_clearance_status', $titleStatus)
                        ->orWhere('title_document_type', 'like', "%{$escaped}%");
                });
            })
            ->when($filters['keyword'] ?? null, function (Builder $q, $keyword) {
                $escaped = $this->escapeLike((string) $keyword);
                $q->where(function (Builder $sub) use ($escaped) {
                    $sub->where('title', 'like', "%{$escaped}%")
                        ->orWhere('property_code', 'like', "%{$escaped}%")
                        ->orWhere('description', 'like', "%{$escaped}%")
                        ->orWhere('location_address', 'like', "%{$escaped}%")
                        ->orWhere('location_city', 'like', "%{$escaped}%")
                        ->orWhere('location_state', 'like', "%{$escaped}%")
                        ->orWhereHas('estate', fn (Builder $eq) => $eq->where('name', 'like', "%{$escaped}%"));
                });
            });

        $sort = $filters['sort'] ?? 'newest';

        match ($sort) {
            'price_asc'  => $query->orderBy('min_investment_amount', 'asc')->orderByDesc('id'),
            'price_desc' => $query->orderBy('min_investment_amount', 'desc')->orderByDesc('id'),
            'popular'    => $query->orderByDesc('popularity_score')->orderByDesc('published_at'),
            'roi_desc'   => $query->orderByDesc('expected_roi_percent')->orderByDesc('published_at'),
            default      => $query->latest('published_at')->orderByDesc('id'),
        };

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * Get featured active properties.
     */
    public function featured(int $limit = 6): Collection
    {
        return Property::with([
            'media' => fn ($q) => $q->where('is_featured', true),
            'estate:id,uuid,name,slug',
        ])
            ->where('status', PropertyStatus::ACTIVE)
            ->orderByDesc('is_featured')
            ->latest('published_at')
            ->limit($limit)
            ->get();
    }

    /**
     * Get recently published active properties.
     */
    public function recentlyAdded(int $limit = 6): Collection
    {
        return Property::with([
            'media' => fn ($q) => $q->where('is_featured', true),
            'estate:id,uuid,name,slug',
        ])
            ->where('status', PropertyStatus::ACTIVE)
            ->latest('published_at')
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Get active featured estates for homepage & catalog highlights.
     */
    public function featuredEstates(int $limit = 4): Collection
    {
        return Estate::withCount([
            'phases',
            'properties' => fn (Builder $q) => $q->where('status', PropertyStatus::ACTIVE),
        ])
            ->whereIn('status', [PropertyStatus::ACTIVE->value, PropertyStatus::AVAILABLE->value])
            ->orderByDesc('is_featured')
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Retrieve up to 4 properties side-by-side for public comparison (never exposing draft/private properties to public).
     *
     * @param array<int, string> $identifiers Slugs or UUIDs
     */
    public function compare(array $identifiers, ?User $viewer = null): Collection
    {
        $clean = array_values(array_unique(array_filter(array_map(
            static fn ($id) => trim((string) $id),
            $identifiers
        ))));
        $clean = array_slice($clean, 0, 4);

        if ($clean === []) {
            return new Collection();
        }

        $canManage = $viewer && ($viewer->hasRole('super_admin') || $viewer->can('manage_properties'));

        return Property::with([
            'media' => fn ($q) => $q->where('is_featured', true),
            'estate:id,uuid,name,slug,title_document_type',
        ])
            ->withCount([
                'plots as plots_total_count',
                'plots as plots_available_count' => fn (Builder $q) => $q->where('status', PlotStatus::AVAILABLE),
            ])
            ->where(function (Builder $q) use ($clean) {
                $q->whereIn('slug', $clean)->orWhereIn('uuid', $clean);
            })
            ->when(! $canManage, function (Builder $q) {
                $q->whereIn('status', [PropertyStatus::ACTIVE, PropertyStatus::FULLY_FUNDED]);
            })
            ->get();
    }

    /**
     * Provide dynamic filter dropdown options for marketplace discovery.
     *
     * @return array<string, mixed>
     */
    public function filterOptions(): array
    {
        $states = Property::where('status', PropertyStatus::ACTIVE)
            ->whereNotNull('location_state')
            ->distinct()
            ->orderBy('location_state')
            ->pluck('location_state')
            ->values();

        $countries = Country::orderBy('name')->get(['id', 'name', 'iso_code']);

        return [
            'countries'        => $countries,
            'states'           => $states,
            'propertyTypes'    => collect(PropertyType::cases())->map(fn ($t) => ['value' => $t->value, 'label' => $t->label()])->values(),
            'investmentModels' => collect(InvestmentModel::cases())->map(fn ($m) => ['value' => $m->value, 'label' => $m->label()])->values(),
            'titleStatuses'    => collect(LegalClearanceStatus::cases())->map(fn ($s) => ['value' => $s->value, 'label' => $s->label()])->values(),
            'sortOptions'      => [
                ['value' => 'newest', 'label' => 'Newest Listings'],
                ['value' => 'price_asc', 'label' => 'Price: Low to High'],
                ['value' => 'price_desc', 'label' => 'Price: High to Low'],
                ['value' => 'popular', 'label' => 'Most Popular'],
                ['value' => 'roi_desc', 'label' => 'Highest Projected ROI'],
            ],
        ];
    }

    protected function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
