<?php

use App\Models\City;
use App\Models\District;
use App\Models\Province;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']), 'api');
});

it('lists cities paginated by 10 and ordered by code', function () {
    $province = Province::create(['code' => 'ACEH', 'name' => 'Aceh']);

    City::create(['province_id' => $province->id, 'code' => '11.72', 'name' => 'Kota Sabang']);
    City::create(['province_id' => $province->id, 'code' => '11.01', 'name' => 'Kabupaten Aceh Selatan']);
    City::create(['province_id' => $province->id, 'code' => '11.71', 'name' => 'Kota Banda Aceh']);

    $response = $this->getJson('/api/cities');

    $response->assertOk()
        ->assertJsonStructure([
            'data' => [
                '*' => ['id', 'province_id', 'code', 'name', 'created_at', 'updated_at'],
            ],
            'links',
            'meta',
        ]);

    $codes = collect($response->json('data'))->pluck('code')->all();
    expect($codes)->toBe(['11.01', '11.71', '11.72']);
});

it('lists cities for a specific province ordered by code and returns 404 for missing province', function () {
    $aceh = Province::create(['code' => 'ACEH', 'name' => 'Aceh']);
    $ntb = Province::create(['code' => 'NTB', 'name' => 'Nusa Tenggara Barat']);

    City::create(['province_id' => $aceh->id, 'code' => '11.71', 'name' => 'Kota Banda Aceh']);
    City::create(['province_id' => $aceh->id, 'code' => '11.01', 'name' => 'Kabupaten Aceh Selatan']);
    City::create(['province_id' => $ntb->id, 'code' => '52.71', 'name' => 'Kota Mataram']);

    $response = $this->getJson("/api/provinces/{$aceh->id}/cities");

    $response->assertOk()
        ->assertJsonStructure(['data', 'links', 'meta']);

    $codes = collect($response->json('data'))->pluck('code')->all();
    expect($codes)->toBe(['11.01', '11.71']);

    $this->getJson('/api/provinces/99999/cities')
        ->assertNotFound()
        ->assertJson(['message' => 'Data not found.']);
});

it('shows city detail with its parent province and returns 404 when missing', function () {
    $province = Province::create(['code' => 'ACEH', 'name' => 'Aceh']);
    $city = City::create(['province_id' => $province->id, 'code' => '11.71', 'name' => 'Kota Banda Aceh']);

    $this->getJson("/api/cities/{$city->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $city->id)
        ->assertJsonPath('data.province.id', $province->id)
        ->assertJsonPath('data.province.code', 'ACEH');

    $this->getJson('/api/cities/99999')
        ->assertNotFound()
        ->assertJson(['message' => 'Data not found.']);
});

it('validates and creates a city', function () {
    $province = Province::create(['code' => 'ACEH', 'name' => 'Aceh']);
    $deletedProvince = Province::create(['code' => 'OLD', 'name' => 'Old Province']);
    $deletedProvince->delete();

    $this->postJson('/api/cities', [
        'province_id' => $province->id,
        'code' => '99.99',
        'name' => 'Kota Uji',
    ])->assertCreated()
        ->assertJsonPath('data.code', '99.99');

    $this->postJson('/api/cities', [
        'province_id' => $province->id,
        'code' => '99.99',
        'name' => 'Kota Duplikat',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['code']);

    $this->postJson('/api/cities', [
        'province_id' => 99999,
        'code' => '99.98',
        'name' => 'Kota Invalid',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['province_id']);

    $this->postJson('/api/cities', [
        'province_id' => $deletedProvince->id,
        'code' => '99.97',
        'name' => 'Kota Deleted Province',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['province_id']);
});

it('updates a city via PUT and PATCH', function () {
    $province = Province::create(['code' => 'ACEH', 'name' => 'Aceh']);
    $city = City::create(['province_id' => $province->id, 'code' => '99.99', 'name' => 'Kota Uji']);

    $this->putJson("/api/cities/{$city->id}", [
        'name' => 'Hanya Nama',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['province_id', 'code']);

    $this->putJson("/api/cities/{$city->id}", [
        'province_id' => $province->id,
        'code' => '99.99',
        'name' => 'Kota Uji PUT',
    ])->assertOk()
        ->assertJsonPath('data.name', 'Kota Uji PUT');

    $this->patchJson("/api/cities/{$city->id}", [
        'name' => 'Kota Uji Baru',
    ])->assertOk()
        ->assertJsonPath('data.code', '99.99')
        ->assertJsonPath('data.name', 'Kota Uji Baru');
});

it('soft deletes a city and prevents deleting a province that still has cities or a city with districts', function () {
    $province = Province::create(['code' => 'ACEH', 'name' => 'Aceh']);
    $cityWithDistrict = City::create(['province_id' => $province->id, 'code' => '11.71', 'name' => 'Kota Banda Aceh']);
    $emptyCity = City::create(['province_id' => $province->id, 'code' => '99.99', 'name' => 'Kota Uji']);

    District::create(['city_id' => $cityWithDistrict->id, 'code' => '11.71.01', 'name' => 'Baiturrahman']);

    $this->deleteJson("/api/provinces/{$province->id}")
        ->assertStatus(409)
        ->assertJson(['message' => 'Province still has cities.']);

    $this->deleteJson("/api/cities/{$cityWithDistrict->id}")
        ->assertStatus(409)
        ->assertJson(['message' => 'City still has districts.']);

    $this->deleteJson("/api/cities/{$emptyCity->id}")
        ->assertNoContent();

    $this->assertSoftDeleted('cities', ['id' => $emptyCity->id]);
});
