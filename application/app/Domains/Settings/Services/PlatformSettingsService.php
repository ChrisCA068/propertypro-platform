<?php

namespace App\Domains\Settings\Services;

use App\Domains\Settings\Models\PlatformSetting;
use Illuminate\Support\Facades\Crypt;

class PlatformSettingsService
{
    public function getGroup(string $group, bool $maskSecrets = true): array
    {
        return PlatformSetting::where('group', $group)
            ->get()
            ->mapWithKeys(function (PlatformSetting $setting) use ($maskSecrets) {
                $plain = $setting->getDecryptedValue();

                return [
                    $setting->key => ($setting->is_encrypted && $maskSecrets)
                        ? PlatformSetting::maskSecret($plain)
                        : $plain,
                ];
            })
            ->all();
    }

    public function setMany(string $group, array $values, array $encryptedKeys = [], ?int $userId = null): void
    {
        foreach ($values as $key => $value) {
            $isEncrypted = in_array($key, $encryptedKeys, true);

            // Skip overwriting an encrypted secret if the submitted value is blank or masked
            if ($isEncrypted && ($value === null || $value === '' || str_contains((string) $value, '••••'))) {
                continue;
            }

            $storedValue = $isEncrypted && $value !== null
                ? Crypt::encryptString((string) $value)
                : ($value === null ? null : (string) $value);

            PlatformSetting::updateOrCreate(
                ['key' => $key],
                [
                    'group'         => $group,
                    'value'         => $storedValue,
                    'is_encrypted'  => $isEncrypted,
                    'updated_by_id' => $userId,
                ]
            );
        }
    }
}
