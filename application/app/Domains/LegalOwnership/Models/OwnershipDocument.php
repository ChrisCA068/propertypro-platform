<?php

namespace App\Domains\LegalOwnership\Models;

use App\Domains\LegalOwnership\Enums\OwnershipDocumentType;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class OwnershipDocument extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'ownership_documents';

    protected $fillable = [
        'uuid',
        'ownership_record_id',
        'document_type',
        'title',
        'file_disk',
        'file_path',
        'file_hash_sha256',
        'mime_type',
        'file_size_bytes',
        'is_executed',
        'executed_at',
        'uploaded_by_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     * Prevents internal storage disk paths from leaking into Inertia DOM.
     *
     * @var list<string>
     */
    protected $hidden = [
        'file_path',
    ];

    protected function casts(): array
    {
        return [
            'document_type'   => OwnershipDocumentType::class,
            'file_size_bytes' => 'integer',
            'is_executed'     => 'boolean',
            'executed_at'     => 'datetime',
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

    public function ownershipRecord(): BelongsTo
    {
        return $this->belongsTo(PropertyOwnershipRecord::class, 'ownership_record_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_id');
    }

    public function accessLogs(): HasMany
    {
        return $this->hasMany(OwnershipDocumentAccessLog::class, 'document_id');
    }
}
