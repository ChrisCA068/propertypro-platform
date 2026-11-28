<?php

namespace App\Domains\Geography\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Automatically populates 16-byte binary UUIDs on creation and formats them as strings.
 */
trait HasBinaryUuid
{
    protected function initializeHasBinaryUuid(): void
    {
        $this->makeHidden(['uuid']);
    }

    protected static function bootHasBinaryUuid(): void
    {
        static::creating(function (Model $model): void {
            if (empty($model->uuid)) {
                $model->uuid = Str::uuid()->getBytes();
            }
        });
    }

    public function uuidString(): ?string
    {
        if (empty($this->uuid)) {
            return null;
        }

        $hex = bin2hex((string) $this->uuid);
        if (strlen($hex) !== 32) {
            return null;
        }

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12)
        );
    }
}
