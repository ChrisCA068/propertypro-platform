<?php

namespace App\Domains\KYC\Models;

use App\Domains\KYC\Enums\KycDocumentType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KycDocument extends Model
{
    use HasFactory;

    protected $table = 'kyc_documents';

    protected $fillable = [
        'kyc_profile_id',
        'document_type',
        'document_number_encrypted',
        'file_disk',
        'file_path',
        'file_mime_type',
        'file_size_bytes',
        'document_status',
        'rejection_reason',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'document_number_encrypted',
        'file_path',
    ];

    protected function casts(): array
    {
        return [
            'document_type'             => KycDocumentType::class,
            'document_number_encrypted' => 'encrypted',
            'file_size_bytes'           => 'integer',
        ];
    }

    public function kycProfile(): BelongsTo
    {
        return $this->belongsTo(KycProfile::class);
    }
}
