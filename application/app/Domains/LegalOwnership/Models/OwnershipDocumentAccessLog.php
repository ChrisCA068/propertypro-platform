<?php

namespace App\Domains\LegalOwnership\Models;

use App\Domains\LegalOwnership\Enums\DocumentAccessAction;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OwnershipDocumentAccessLog extends Model
{
    public $timestamps = false;

    protected $table = 'ownership_document_access_logs';

    protected $fillable = [
        'document_id',
        'user_id',
        'ip_address',
        'user_agent',
        'access_action',
        'access_reason',
        'accessed_at',
    ];

    protected function casts(): array
    {
        return [
            'access_action' => DocumentAccessAction::class,
            'accessed_at'   => 'datetime',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(OwnershipDocument::class, 'document_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
