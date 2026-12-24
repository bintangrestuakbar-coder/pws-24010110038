<?php

use App\Models\City;
use App\Models\District;
use App\Models\Province;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']), 'api');
});

it('seeds province aceh, 4 cities, and 8 districts for NIM 24010110038', function () {
    $this->seed(DatabaseSeeder::class);

    $aceh = Province::where('code', 'ACEH')->first();
    expect($aceh)->not->toBeNull();
    expect($aceh->cities()->count())->toBe(4);
    expect(District::count())->toBe(8);
});

it('lists districts paginated by 10 and ordered by code', function () {
    $province = Province::create(['code' => 'ACEH', 'name' => 'Aceh']);
    $city = City::create(['province_id' => $province->id, 'code' => '11.71', 'name' => 'Kota Banda Aceh']);

    District::create(['city_id' => $city->id, 'code' => '11.71.02', 'name' => 'Kuta Alam']);
    District::create(['city_id' => $city->id, 'code' => '11.71.01', 'name' => 'Baiturrahman']);

    $response = $this->getJson('/api/districts');

    $response->assertOk()
        ->assertJsonStructure([
            'data' => [
                '*' => ['id', 'city_id', 'code', 'name', 'created_at', 'updated_at'],
            ],
            'links',
            'meta',
        ]);

    $codes = collect($response->json('data'))->pluck('code')->all();
    expect($codes)->toBe(['11.71.01', '11.71.02']);
});

it('lists districts for a specific city ordered by code and returns 404 for missing city', function () {
    $province = Province::create(['code' => 'ACEH', 'name' => 'Aceh']);
    $bandaAceh = City::create(['province_id' => $province->id, 'code' => '11.71', 'name' => 'Kota Banda Aceh']);
    $sabang = City::create(['province_id' => $province->id, 'code' => '11.72', 'name' => 'Kota Sabang']);

    District::create(['city_id' => $bandaAceh->id, 'code' => '11.71.02', 'name' => 'Kuta Alam']);
    District::create(['city_id' => $bandaAceh->id, 'code' => '11.71.01', 'name' => 'Baiturrahman']);
    District::create(['city_id' => $sabang->id, 'code' => '11.72.01', 'name' => 'Sukakarya']);

    $response = $this->getJson("/api/cities/{$bandaAceh->id}/districts");

    $response->assertOk()
        ->assertJsonStructure(['data', 'links', 'meta']);

    $codes = collect($response->json('data'))->pluck('code')->all();
    expect($codes)->toBe(['11.71.01', '11.71.02']);

    $this->getJson('/api/cities/99999/districts')
        ->assertNotFound()
        ->assertJson(['message' => 'Data not found.']);
});

it('shows district detail with its parent city and returns 404 when missing', function () {
    $province = Province::create(['code' => 'ACEH', 'name' => 'Aceh']);
    $city = City::create(['province_id' => $province->id, 'code' => '11.71', 'name' => 'Kota Banda Aceh']);
    $district = District::create(['city_id' => $city->id, 'code' => '11.71.01', 'name' => 'Baiturrahman']);

    $this->getJson("/api/districts/{$district->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $district->id)
        ->assertJsonPath('data.city.id', $city->id)
        ->assertJsonPath('data.city.code', '11.71');

    $this->getJson('/api/districts/99999')
        ->assertNotFound()
        ->assertJson(['message' => 'Data not found.']);
});

it('validates and creates a district', function () {
    $province = Province::create(['code' => 'ACEH', 'name' => 'Aceh']);
    $city = City::create(['province_id' => $province->id, 'code' => '11.71', 'name' => 'Kota Banda Aceh']);
    $deletedCity = City::create(['province_id' => $province->id, 'code' => '11.99', 'name' => 'Deleted City']);
    $deletedCity->delete();

    $this->postJson('/api/districts', [
        'city_id' => $city->id,
        'code' => '99.99.01',
        'name' => 'Kecamatan Uji',
    ])->assertCreated()
        ->assertJsonPath('data.code', '99.99.01');

    $this->postJson('/api/districts', [
        'city_id' => $city->id,
        'code' => '99.99.01',
        'name' => 'Kecamatan Duplikat',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['code']);

    $this->postJson('/api/districts', [
        'city_id' => 99999,
        'code' => '99.99.02',
        'name' => 'Kecamatan Invalid',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['city_id']);

    $this->postJson('/api/districts', [
        'city_id' => $deletedCity->id,
        'code' => '99.99.03',
        'name' => 'Kecamatan Deleted City',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['city_id']);
});

it('updates a district via PUT and PATCH', function () {
    $province = Province::create(['code' => 'ACEH', 'name' => 'Aceh']);
    $city = City::create(['province_id' => $province->id, 'code' => '11.71', 'name' => 'Kota Banda Aceh']);
    $district = District::create(['city_id' => $city->id, 'code' => '99.99.01', 'name' => 'Kecamatan Uji']);

    $this->putJson("/api/districts/{$district->id}", [
        'name' => 'Hanya Nama',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['city_id', 'code']);

    $this->putJson("/api/districts/{$district->id}", [
        'city_id' => $city->id,
        'code' => '99.99.01',
        'name' => 'Kecamatan Uji PUT',
    ])->assertOk()
        ->assertJsonPath('data.name', 'Kecamatan Uji PUT');

    $this->patchJson("/api/districts/{$district->id}", [
        'name' => 'Kecamatan Uji Baru',
    ])->assertOk()
        ->assertJsonPath('data.code', '99.99.01')
        ->assertJsonPath('data.name', 'Kecamatan Uji Baru');
});

it('soft deletes a district', function () {
    $province = Province::create(['code' => 'ACEH', 'name' => 'Aceh']);
    $city = City::create(['province_id' => $province->id, 'code' => '11.71', 'name' => 'Kota Banda Aceh']);
    $district = District::create(['city_id' => $city->id, 'code' => '99.99.01', 'name' => 'Kecamatan Uji']);

    $this->deleteJson("/api/districts/{$district->id}")
        ->assertNoContent();

    $this->assertSoftDeleted('districts', ['id' => $district->id]);
});

it('returns Endpoint not found for unknown api routes', function () {
    $this->getJson('/api/unknown-endpoint')
        ->assertNotFound()
        ->assertJson(['message' => 'Endpoint not found.']);
});
