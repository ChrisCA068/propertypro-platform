<?php

namespace Database\Seeders;

use App\Domains\KYC\Models\KycRequirementConfig;
use Illuminate\Database\Seeder;

class KycRequirementSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['investor', 'agent'] as $accountType) {
            foreach (KycRequirementConfig::defaultMatrix($accountType) as $row) {
                KycRequirementConfig::firstOrCreate(
                    [
                        'account_type'  => $row['account_type'],
                        'document_type' => $row['document_type'],
                    ],
                    $row
                );
            }
        }
    }
}
