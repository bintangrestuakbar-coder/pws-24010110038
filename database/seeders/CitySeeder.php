<?php

namespace Database\Seeders;

use App\Models\City;
use App\Models\Province;
use Illuminate\Database\Seeder;

class CitySeeder extends Seeder
{
    public function run(): void
    {
        $province = Province::where('code', 'ACEH')->firstOrFail();

        $cities = [
            ['code' => '11.01', 'name' => 'Kabupaten Aceh Selatan'],
            ['code' => '11.06', 'name' => 'Kabupaten Aceh Besar'],
            ['code' => '11.71', 'name' => 'Kota Banda Aceh'],
            ['code' => '11.72', 'name' => 'Kota Sabang'],
        ];

        foreach ($cities as $city) {
            City::updateOrCreate(
                ['code' => $city['code']],
                [
                    'province_id' => $province->id,
                    'name' => $city['name'],
                ]
            );
        }
    }
}
