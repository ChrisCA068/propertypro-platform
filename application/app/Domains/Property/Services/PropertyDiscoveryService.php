<?php

namespace App\Domains\Property\Services;

use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Models\Property;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class PropertyDiscoveryService
{
    /**
     * Search and filter property inventory with faceted queries.
     *
     * @param array<string, mixed> $filters
     * @param int $perPage
     * @return LengthAwarePaginator
     */
    public function search(array $filters = [], int $perPage = 12): LengthAwarePaginator
    {
        $query = Property::with(['media' => fn ($q) => $q->where('is_featured', true)])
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
            ->when($filters['city'] ?? null, function (Builder $q, $city) {
                $q->where('location_city', 'like', "%{$city}%");
            })
            ->when($filters['min_price'] ?? null, function (Builder $q, $min) {
                $q->where('min_investment_amount', '>=', (float) $min);
            })
            ->when($filters['max_price'] ?? null, function (Builder $q, $max) {
                $q->where('min_investment_amount', '<=', (float) $max);
            })
            ->when($filters['keyword'] ?? null, function (Builder $q, $keyword) {
                $q->where(function (Builder $sub) use ($keyword) {
                    $sub->where('title', 'like', "%{$keyword}%")
                        ->orWhere('description', 'like', "%{$keyword}%")
                        ->orWhere('location_address', 'like', "%{$keyword}%")
                        ->orWhere('location_city', 'like', "%{$keyword}%");
                });
            });

        return $query->latest('published_at')->paginate($perPage);
    }

    /**
     * Get featured active properties.
     */
    public function featured(int $limit = 6): Collection
    {
        return Property::with(['media' => fn ($q) => $q->where('is_featured', true)])
            ->where('status', PropertyStatus::ACTIVE)
            ->latest('published_at')
            ->limit($limit)
            ->get();
    }
}
