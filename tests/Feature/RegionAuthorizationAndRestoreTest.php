<?php

use App\Models\City;
use App\Models\District;
use App\Models\Province;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;

uses(RefreshDatabase::class);

function loginAsEmail(string $email, string $password): string
{
    auth('api')->unsetToken();
    auth()->forgetGuards();

    return test()->postJson('/api/auth/login', [
        'email' => $email,
        'password' => $password,
    ])->assertOk()->json('access_token');
}

it('seeds admin, operator, and user accounts and keeps role out of fillable attributes', function () {
    $this->seed(UserSeeder::class);

    $admin = User::where('email', 'admin@example.com')->first();
    $operator = User::where('email', 'operator@example.com')->first();
    $user = User::where('email', 'user@example.com')->first();

    expect($admin)->not->toBeNull()
        ->and($admin->role)->toBe('admin')
        ->and($admin->isAdmin())->toBeTrue()
        ->and($admin->isOperator())->toBeFalse();

    expect($operator)->not->toBeNull()
        ->and($operator->role)->toBe('operator')
        ->and($operator->isOperator())->toBeTrue()
        ->and($operator->isAdmin())->toBeFalse();

    expect($user)->not->toBeNull()
        ->and($user->role)->toBe('user')
        ->and($user->isAdmin())->toBeFalse()
        ->and($user->isOperator())->toBeFalse();

    $massAssigned = new User([
        'name' => 'Mass Assigned',
        'email' => 'mass@example.com',
        'password' => 'secret123',
        'role' => 'admin',
    ]);

    expect($massAssigned->role)->toBeNull();
});

it('defines manage-provinces, manage-regions, and restore-regions gate matrix correctly', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $operator = User::factory()->create(['role' => 'operator']);
    $user = User::factory()->create(['role' => 'user']);

    expect(Gate::forUser($admin)->allows('manage-provinces'))->toBeTrue()
        ->and(Gate::forUser($operator)->denies('manage-provinces'))->toBeTrue()
        ->and(Gate::forUser($user)->denies('manage-provinces'))->toBeTrue();

    expect(Gate::forUser($admin)->allows('manage-regions'))->toBeTrue()
        ->and(Gate::forUser($operator)->allows('manage-regions'))->toBeTrue()
        ->and(Gate::forUser($user)->denies('manage-regions'))->toBeTrue();

    expect(Gate::forUser($admin)->allows('restore-regions'))->toBeTrue()
        ->and(Gate::forUser($operator)->denies('restore-regions'))->toBeTrue()
        ->and(Gate::forUser($user)->denies('restore-regions'))->toBeTrue();
});

it('returns 401 without a token or with a corrupted token on all city and district endpoints', function () {
    $province = Province::create(['code' => 'ACEH', 'name' => 'Aceh']);
    $city = City::create(['province_id' => $province->id, 'code' => '11.71', 'name' => 'Kota Banda Aceh']);
    $district = District::create(['city_id' => $city->id, 'code' => '11.71.01', 'name' => 'Baiturrahman']);

    $endpoints = [
        ['GET', '/api/cities'],
        ['GET', "/api/provinces/{$province->id}/cities"],
        ['GET', "/api/cities/{$city->id}"],
        ['POST', '/api/cities'],
        ['PUT', "/api/cities/{$city->id}"],
        ['PATCH', "/api/cities/{$city->id}"],
        ['DELETE', "/api/cities/{$city->id}"],
        ['POST', "/api/cities/{$city->id}/restore"],
        ['GET', '/api/districts'],
        ['GET', "/api/cities/{$city->id}/districts"],
        ['GET', "/api/districts/{$district->id}"],
        ['POST', '/api/districts'],
        ['PUT', "/api/districts/{$district->id}"],
        ['PATCH', "/api/districts/{$district->id}"],
        ['DELETE', "/api/districts/{$district->id}"],
        ['POST', "/api/districts/{$district->id}/restore"],
    ];

    foreach ($endpoints as [$method, $uri]) {
        $this->json($method, $uri)
            ->assertUnauthorized()
            ->assertJson(['message' => 'Unauthenticated.']);

        $this->withToken('invalid.jwt.token')
            ->json($method, $uri)
            ->assertUnauthorized();
    }
});

it('allows user to read cities and districts but forbids all writes and restores without mutating data', function () {
    $this->seed(UserSeeder::class);
    $province = Province::create(['code' => 'ACEH', 'name' => 'Aceh']);
    $city = City::create(['province_id' => $province->id, 'code' => '11.71', 'name' => 'Kota Banda Aceh']);
    $district = District::create(['city_id' => $city->id, 'code' => '11.71.01', 'name' => 'Baiturrahman']);
    $deletedCity = City::create(['province_id' => $province->id, 'code' => '11.99', 'name' => 'Kota Terhapus']);
    $deletedCity->delete();
    $deletedDistrict = District::create(['city_id' => $city->id, 'code' => '11.71.99', 'name' => 'Kecamatan Terhapus']);
    $deletedDistrict->delete();

    $token = loginAsEmail('user@example.com', 'user123');

    $this->withToken($token)->getJson('/api/cities')->assertOk();
    $this->withToken($token)->getJson("/api/provinces/{$province->id}/cities")->assertOk();
    $this->withToken($token)->getJson("/api/cities/{$city->id}")->assertOk();
    $this->withToken($token)->getJson('/api/districts')->assertOk();
    $this->withToken($token)->getJson("/api/cities/{$city->id}/districts")->assertOk();
    $this->withToken($token)->getJson("/api/districts/{$district->id}")->assertOk();

    $this->withToken($token)
        ->postJson('/api/cities', ['province_id' => $province->id, 'code' => '99.99', 'name' => 'Kota Baru'])
        ->assertForbidden()
        ->assertJson(['message' => 'This action is unauthorized.']);

    $this->withToken($token)
        ->patchJson("/api/cities/{$city->id}", ['name' => 'Diubah'])
        ->assertForbidden();

    $this->withToken($token)
        ->deleteJson("/api/cities/{$city->id}")
        ->assertForbidden();

    $this->withToken($token)
        ->postJson("/api/cities/{$deletedCity->id}/restore")
        ->assertForbidden()
        ->assertJson(['message' => 'This action is unauthorized.']);

    $this->withToken($token)
        ->postJson('/api/districts', ['city_id' => $city->id, 'code' => '99.99.01', 'name' => 'Kecamatan Baru'])
        ->assertForbidden()
        ->assertJson(['message' => 'This action is unauthorized.']);

    $this->withToken($token)
        ->patchJson("/api/districts/{$district->id}", ['name' => 'Diubah'])
        ->assertForbidden();

    $this->withToken($token)
        ->deleteJson("/api/districts/{$district->id}")
        ->assertForbidden();

    $this->withToken($token)
        ->postJson("/api/districts/{$deletedDistrict->id}/restore")
        ->assertForbidden()
        ->assertJson(['message' => 'This action is unauthorized.']);

    $this->assertDatabaseMissing('cities', ['code' => '99.99']);
    $this->assertDatabaseMissing('districts', ['code' => '99.99.01']);
    $this->assertDatabaseHas('cities', ['id' => $city->id, 'name' => 'Kota Banda Aceh', 'deleted_at' => null]);
    $this->assertDatabaseHas('districts', ['id' => $district->id, 'name' => 'Baiturrahman', 'deleted_at' => null]);
    $this->assertSoftDeleted('cities', ['id' => $deletedCity->id]);
    $this->assertSoftDeleted('districts', ['id' => $deletedDistrict->id]);
});

it('allows operator to manage cities and districts but forbids province writes and restores', function () {
    $this->seed(UserSeeder::class);
    $province = Province::create(['code' => 'ACEH', 'name' => 'Aceh']);

    $token = loginAsEmail('operator@example.com', 'operator123');

    $this->withToken($token)
        ->postJson('/api/provinces', ['code' => 'BLI', 'name' => 'Bali'])
        ->assertForbidden()
        ->assertJson(['message' => 'This action is unauthorized.']);

    $this->withToken($token)
        ->patchJson("/api/provinces/{$province->id}", ['name' => 'Aceh Baru'])
        ->assertForbidden();

    $this->withToken($token)
        ->deleteJson("/api/provinces/{$province->id}")
        ->assertForbidden();

    $cityId = $this->withToken($token)
        ->postJson('/api/cities', ['province_id' => $province->id, 'code' => '99.99', 'name' => 'Kota Operator'])
        ->assertCreated()
        ->json('data.id');

    $this->withToken($token)
        ->patchJson("/api/cities/{$cityId}", ['name' => 'Kota Operator Update'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Kota Operator Update');

    $districtId = $this->withToken($token)
        ->postJson('/api/districts', ['city_id' => $cityId, 'code' => '99.99.01', 'name' => 'Kec Operator'])
        ->assertCreated()
        ->json('data.id');

    $this->withToken($token)
        ->patchJson("/api/districts/{$districtId}", ['name' => 'Kec Operator Update'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Kec Operator Update');

    $this->withToken($token)
        ->deleteJson("/api/districts/{$districtId}")
        ->assertNoContent();

    $this->withToken($token)
        ->deleteJson("/api/cities/{$cityId}")
        ->assertNoContent();

    $this->withToken($token)
        ->postJson("/api/cities/{$cityId}/restore")
        ->assertForbidden()
        ->assertJson(['message' => 'This action is unauthorized.']);

    $this->withToken($token)
        ->postJson("/api/districts/{$districtId}/restore")
        ->assertForbidden()
        ->assertJson(['message' => 'This action is unauthorized.']);

    $this->assertSoftDeleted('cities', ['id' => $cityId]);
    $this->assertSoftDeleted('districts', ['id' => $districtId]);
});

it('allows admin to restore soft-deleted cities and districts and enforces 404 and 409 rules', function () {
    $this->seed(UserSeeder::class);
    $activeProvince = Province::create(['code' => 'ACEH', 'name' => 'Aceh']);
    $deletedProvince = Province::create(['code' => 'OLD', 'name' => 'Provinsi Terhapus']);

    $city = City::create(['province_id' => $activeProvince->id, 'code' => '99.99', 'name' => 'Kota Uji']);
    $district = District::create(['city_id' => $city->id, 'code' => '99.99.01', 'name' => 'Kecamatan Uji']);

    $orphanCity = City::create(['province_id' => $deletedProvince->id, 'code' => '98.98', 'name' => 'Kota Induk Terhapus']);
    $orphanCity->delete();
    $deletedProvince->delete();

    $orphanDistrict = District::create(['city_id' => $orphanCity->id, 'code' => '98.98.01', 'name' => 'Kec Induk Terhapus']);
    $orphanDistrict->delete();

    $token = loginAsEmail('admin@example.com', 'admin123');

    $this->withToken($token)
        ->postJson("/api/cities/{$city->id}/restore")
        ->assertNotFound()
        ->assertJson(['message' => 'Data not found.']);

    $this->withToken($token)
        ->postJson('/api/cities/99999/restore')
        ->assertNotFound()
        ->assertJson(['message' => 'Data not found.']);

    $this->withToken($token)
        ->postJson("/api/districts/{$district->id}/restore")
        ->assertNotFound()
        ->assertJson(['message' => 'Data not found.']);

    $this->withToken($token)
        ->postJson('/api/districts/99999/restore')
        ->assertNotFound()
        ->assertJson(['message' => 'Data not found.']);

    $this->withToken($token)
        ->postJson("/api/cities/{$orphanCity->id}/restore")
        ->assertStatus(409)
        ->assertJson(['message' => 'Province is deleted.']);

    $this->withToken($token)
        ->postJson("/api/districts/{$orphanDistrict->id}/restore")
        ->assertStatus(409)
        ->assertJson(['message' => 'City is deleted.']);

    $this->assertSoftDeleted('cities', ['id' => $orphanCity->id]);
    $this->assertSoftDeleted('districts', ['id' => $orphanDistrict->id]);

    $district->delete();
    $city->delete();

    $this->withToken($token)
        ->postJson("/api/cities/{$city->id}/restore")
        ->assertOk()
        ->assertJsonPath('data.id', $city->id)
        ->assertJsonPath('data.code', '99.99');

    $this->withToken($token)
        ->postJson("/api/districts/{$district->id}/restore")
        ->assertOk()
        ->assertJsonPath('data.id', $district->id)
        ->assertJsonPath('data.code', '99.99.01');

    $this->assertNotSoftDeleted('cities', ['id' => $city->id]);
    $this->assertNotSoftDeleted('districts', ['id' => $district->id]);
});
