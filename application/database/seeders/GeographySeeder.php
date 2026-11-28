<?php

namespace Database\Seeders;

use App\Domains\Geography\Models\Country;
use App\Domains\Geography\Models\District;
use App\Domains\Geography\Models\Lga;
use App\Domains\Geography\Models\Locality;
use App\Domains\Geography\Models\State;
use Illuminate\Database\Seeder;

class GeographySeeder extends Seeder
{
    /**
     * Idempotently seed baseline Phase 4.1 geography hierarchy data.
     */
    public function run(): void
    {
        $nigeria = Country::firstOrCreate(
            ['iso_code' => 'NG'],
            ['name' => 'Nigeria']
        );

        $statesSpec = [
            [
                'name'               => 'FCT',
                'code'               => 'FC',
                'is_federal_capital' => true,
                'lgas'               => [
                    'AMAC'  => 'AMAC',
                    'Bwari' => 'BWA',
                ],
                'localities'         => [
                    'Maitama'  => ['code' => 'MAI', 'lgas' => ['AMAC'],          'districts' => ['Maitama Central' => 'MC']],
                    'Wuse'     => ['code' => 'WUS', 'lgas' => ['AMAC'],          'districts' => ['Wuse II' => 'W2']],
                    'Gwarinpa' => ['code' => 'GWA', 'lgas' => ['AMAC', 'Bwari'], 'districts' => ['Gwarinpa Estate' => 'GE']],
                ],
            ],
            [
                'name'               => 'Lagos',
                'code'               => 'LA',
                'is_federal_capital' => false,
                'lgas'               => [
                    'Eti-Osa'     => 'ETI',
                    'Ibeju-Lekki' => 'IBE',
                    'Ikeja'       => 'IKE',
                ],
                'localities'         => [
                    'Lekki'           => ['code' => 'LEK', 'lgas' => ['Eti-Osa', 'Ibeju-Lekki'], 'districts' => ['Lekki Phase 1' => 'LP1']],
                    'Ikoyi'           => ['code' => 'IKO', 'lgas' => ['Eti-Osa'],                'districts' => ['Old Ikoyi' => 'OI']],
                    'Victoria Island' => ['code' => 'VI',  'lgas' => ['Eti-Osa'],                'districts' => ['Victoria Island Central' => 'VIC']],
                    'Ikeja GRA'       => ['code' => 'IGR', 'lgas' => ['Ikeja'],                  'districts' => ['Ikeja GRA Core' => 'IGC']],
                ],
            ],
        ];

        foreach ($statesSpec as $stateData) {
            $state = State::firstOrCreate(
                ['country_id' => $nigeria->id, 'name' => $stateData['name']],
                ['code' => $stateData['code'], 'is_federal_capital' => $stateData['is_federal_capital']]
            );

            $lgaModels = [];
            foreach ($stateData['lgas'] as $lgaName => $lgaCode) {
                $lgaModels[$lgaName] = Lga::firstOrCreate(
                    ['state_id' => $state->id, 'name' => $lgaName],
                    ['code' => $lgaCode]
                );
            }

            foreach ($stateData['localities'] as $localityName => $locSpec) {
                $locality = Locality::firstOrCreate(
                    ['state_id' => $state->id, 'name' => $localityName],
                    ['code' => $locSpec['code']]
                );

                $lgaIds = array_map(fn (string $name) => $lgaModels[$name]->id, $locSpec['lgas']);
                $locality->lgas()->syncWithoutDetaching($lgaIds);

                foreach ($locSpec['districts'] as $districtName => $districtCode) {
                    District::firstOrCreate(
                        ['locality_id' => $locality->id, 'name' => $districtName],
                        ['code' => $districtCode]
                    );
                }
            }
        }
    }
}
