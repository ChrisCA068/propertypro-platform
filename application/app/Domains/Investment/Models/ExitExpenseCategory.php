<?php

namespace App\Domains\Investment\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ExitExpenseCategory extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'exit_expense_categories';

    protected $fillable = [
        'uuid',
        'name',
        'default_percentage_rate',
        'is_active',
        'created_by_id',
    ];

    protected function casts(): array
    {
        return [
            'default_percentage_rate' => 'decimal:4',
            'is_active'               => 'boolean',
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }
}
