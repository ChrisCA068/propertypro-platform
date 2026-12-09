<?php

namespace App\Domains\Settings\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class PlatformSetting extends Model
{
    protected $table = 'platform_settings';

    protected $fillable = [
        'group',
        'key',
        'value',
        'is_encrypted',
        'updated_by_id',
    ];

    protected function casts(): array
    {
        return [
            'is_encrypted' => 'boolean',
        ];
    }

    public function getDecryptedValue(): ?string
    {
        if ($this->value === null || $this->value === '') {
            return null;
        }

        if (! $this->is_encrypted) {
            return $this->value;
        }

        try {
            return Crypt::decryptString($this->value);
        } catch (\Throwable) {
            return null;
        }
    }

    public static function maskSecret(?string $plain): string
    {
        if (! $plain) {
            return '';
        }

        $len = strlen($plain);
        if ($len <= 6) {
            return str_repeat('•', $len);
        }

        return substr($plain, 0, 4) . str_repeat('•', max(4, $len - 8)) . substr($plain, -4);
    }
}
