<?php

namespace App\Domains\Payment\Models;

use App\Domains\Financial\Models\Currency;
use App\Domains\Investment\Models\Instalment;
use App\Domains\Investment\Models\Investment;
use App\Domains\Payment\Enums\PaymentMethod;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Payment extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'payments';

    protected $fillable = [
        'uuid',
        'investment_id',
        'instalment_id',
        'user_id',
        'method',
        'currency',
        'amount',
        'status',
        'idempotency_key',
        'paystack_reference',
        'paystack_access_code',
        'paystack_channel',
        'paystack_response_payload',
        'paystack_verified_at',
        'bank_name',
        'account_number_last4',
        'bank_reference',
        'transfer_date',
        'receipt_disk',
        'receipt_file_path',
        'receipt_mime_type',
        'receipt_size_bytes',
        'reviewed_by_id',
        'reviewed_at',
        'reviewer_notes',
    ];

    /**
     * The attributes that should be hidden for serialization.
     * Prevents gateway payloads and internal server paths from leaking into Inertia DOM.
     *
     * @var list<string>
     */
    protected $hidden = [
        'paystack_response_payload',
        'receipt_file_path',
    ];

    protected function casts(): array
    {
        return [
            'method'                    => PaymentMethod::class,
            'status'                    => PaymentStatus::class,
            'amount'                    => 'decimal:2',
            'paystack_response_payload' => 'array',
            'paystack_verified_at'      => 'datetime',
            'transfer_date'             => 'date',
            'receipt_size_bytes'        => 'integer',
            'reviewed_at'               => 'datetime',
        ];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid();
    }

    public function investment(): BelongsTo
    {
        return $this->belongsTo(Investment::class);
    }

    public function instalment(): BelongsTo
    {
        return $this->belongsTo(Instalment::class, 'instalment_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }

    public function currencyRelation(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency', 'code');
    }
}
