<?php

namespace App\Domains\Geography\Models\Concerns;

use App\Domains\Geography\Models\Country;
use App\Domains\Geography\Models\District;
use App\Domains\Geography\Models\Lga;
use App\Domains\Geography\Models\Locality;
use App\Domains\Geography\Models\State;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Shared direct geographic foreign-key relationships for Estate and Property.
 */
trait HasGeographicLocation
{
    public function countryRecord(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'country_id');
    }

    public function stateRecord(): BelongsTo
    {
        return $this->belongsTo(State::class, 'state_id');
    }

    public function lga(): BelongsTo
    {
        return $this->belongsTo(Lga::class, 'lga_id');
    }

    public function locality(): BelongsTo
    {
        return $this->belongsTo(Locality::class, 'locality_id');
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class, 'district_id');
    }
}
