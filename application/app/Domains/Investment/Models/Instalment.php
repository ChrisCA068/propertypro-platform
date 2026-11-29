<?php

namespace App\Domains\Investment\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Carbon\Carbon;

class Instalment extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'investment_instalments';

    protected $fillable = [
        'uuid',
        'investment_id',
        'due_date',
        'amount_due',
        'amount_paid',
        'status', // pending, paid, overdue, partial
        'paid_at',
    ];

    protected $casts = [
        'due_date'   => 'datetime',
        'paid_at'    => 'datetime',
        'amount_due' => 'decimal:2',
        'amount_paid'=> 'decimal:2',
    ];

    public function investment(): BelongsTo
    {
        return $this->belongsTo(Investment::class);
    }

    /**
     * Get the investor (User) owning this instalment via the related investment.
     */
    public function investor()
    {
        return $this->investment ? $this->investment->user : null;
    }

    /** Generate a new UUID for the model */
    public function newUniqueId(): string
    {
        return (string) Str::uuid();
    }
}
