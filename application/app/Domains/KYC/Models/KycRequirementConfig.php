<?php

namespace App\Domains\KYC\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class KycRequirementConfig extends Model
{
    use HasUuids;

    protected $table = 'kyc_requirement_configs';

    protected $fillable = [
        'uuid',
        'account_type',
        'document_type',
        'label',
        'description',
        'is_required',
        'is_active',
        'sort_order',
        'updated_by_id',
    ];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'is_active'   => 'boolean',
            'sort_order'  => 'integer',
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

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_id');
    }

    /**
     * Return active configurable KYC document requirements for the given account type,
     * falling back to sensible platform defaults if none have been customized yet.
     */
    public static function forAccountType(string $accountType): Collection
    {
        $configured = self::where('account_type', $accountType)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        if ($configured->isNotEmpty()) {
            return $configured;
        }

        return collect(self::defaultMatrix($accountType))->map(fn (array $row) => new self($row));
    }

    /**
     * Default KYC document policy per account type.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function defaultMatrix(string $accountType): array
    {
        $base = [
            [
                'account_type'  => $accountType,
                'document_type' => 'nin_evidence',
                'label'         => 'NIN Slip / Verification Evidence',
                'description'   => 'Official NIMC slip or approved NIN verification document.',
                'is_required'   => true,
                'is_active'     => true,
                'sort_order'    => 1,
            ],
            [
                'account_type'  => $accountType,
                'document_type' => 'government_id',
                'label'         => 'Government-Issued ID',
                'description'   => 'Valid National ID card, International Passport, or Driver\'s License.',
                'is_required'   => true,
                'is_active'     => true,
                'sort_order'    => 2,
            ],
            [
                'account_type'  => $accountType,
                'document_type' => 'passport_photo',
                'label'         => 'Passport Photograph',
                'description'   => 'Clear, recent portrait photograph on a neutral background.',
                'is_required'   => $accountType === 'agent',
                'is_active'     => true,
                'sort_order'    => 3,
            ],
            [
                'account_type'  => $accountType,
                'document_type' => 'proof_of_address',
                'label'         => 'Proof of Address',
                'description'   => 'Recent utility bill or bank statement (within 3 months).',
                'is_required'   => $accountType === 'agent',
                'is_active'     => true,
                'sort_order'    => 4,
            ],
        ];

        return $base;
    }
}
