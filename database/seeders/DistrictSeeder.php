<?php

namespace Database\Seeders;

use App\Models\City;
use App\Models\District;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DistrictSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $districtsByCityCode = [
            '11.01' => [
                ['code' => '11.01.01', 'name' => 'Bakongan'],
                ['code' => '11.01.02', 'name' => 'Kluet Utara'],
            ],
            '11.06' => [
                ['code' => '11.06.01', 'name' => 'Lhoong'],
                ['code' => '11.06.02', 'name' => 'Lhoknga'],
            ],
            '11.71' => [
                ['code' => '11.71.01', 'name' => 'Baiturrahman'],
                ['code' => '11.71.02', 'name' => 'Kuta Alam'],
            ],
            '11.72' => [
                ['code' => '11.72.01', 'name' => 'Sukakarya'],
                ['code' => '11.72.02', 'name' => 'Sukajaya'],
            ],
        ];

        foreach ($districtsByCityCode as $cityCode => $districts) {
            $city = City::where('code', $cityCode)->firstOrFail();

            foreach ($districts as $district) {
                District::updateOrCreate(
                    ['code' => $district['code']],
                    [
                        'city_id' => $city->id,
                        'name' => $district['name'],
                    ]
                );
            }
        }
    }
}
