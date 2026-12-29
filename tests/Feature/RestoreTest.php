<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\District;
use App\Models\Province;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RestoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_restore_city_dan_district_menolak_tanpa_token_401(): void
    {
        $province = Province::create(['code' => 'ACEH', 'name' => 'Aceh']);
        $city = City::create(['province_id' => $province->id, 'code' => '11.71', 'name' => 'Kota Banda Aceh']);
        $district = District::create(['city_id' => $city->id, 'code' => '11.71.01', 'name' => 'Baiturrahman']);

        $district->delete();
        $city->delete();

        $this->postJson("/api/cities/{$city->id}/restore")
            ->assertUnauthorized()
            ->assertJson(['message' => 'Unauthenticated.']);

        $this->postJson("/api/districts/{$district->id}/restore")
            ->assertUnauthorized()
            ->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_restore_city_dan_district_menolak_user_dan_operator_403(): void
    {
        $province = Province::create(['code' => 'ACEH', 'name' => 'Aceh']);
        $city = City::create(['province_id' => $province->id, 'code' => '11.71', 'name' => 'Kota Banda Aceh']);
        $district = District::create(['city_id' => $city->id, 'code' => '11.71.01', 'name' => 'Baiturrahman']);
        $user = User::factory()->create(['role' => 'user']);
        $operator = User::factory()->create(['role' => 'operator']);

        $district->delete();
        $city->delete();

        foreach ([$user, $operator] as $actor) {
            $this->actingAs($actor, 'api')
                ->postJson("/api/cities/{$city->id}/restore")
                ->assertForbidden()
                ->assertJson(['message' => 'This action is unauthorized.']);

            $this->actingAs($actor, 'api')
                ->postJson("/api/districts/{$district->id}/restore")
                ->assertForbidden()
                ->assertJson(['message' => 'This action is unauthorized.']);
        }

        $this->assertSoftDeleted('cities', ['id' => $city->id]);
        $this->assertSoftDeleted('districts', ['id' => $district->id]);
    }

    public function test_restore_city_berhasil_untuk_admin_dan_data_aktif_kembali(): void
    {
        $province = Province::create(['code' => 'ACEH', 'name' => 'Aceh']);
        $city = City::create(['province_id' => $province->id, 'code' => '99.99', 'name' => 'Kota Uji']);
        $admin = User::factory()->create(['role' => 'admin']);
        $city->delete();

        $this->actingAs($admin, 'api')
            ->postJson("/api/cities/{$city->id}/restore")
            ->assertOk()
            ->assertJsonPath('data.id', $city->id)
            ->assertJsonPath('data.code', '99.99');

        $this->assertNotSoftDeleted('cities', ['id' => $city->id]);
    }

    public function test_restore_district_berhasil_untuk_admin_dan_data_aktif_kembali(): void
    {
        $province = Province::create(['code' => 'ACEH', 'name' => 'Aceh']);
        $city = City::create(['province_id' => $province->id, 'code' => '11.71', 'name' => 'Kota Banda Aceh']);
        $district = District::create(['city_id' => $city->id, 'code' => '99.99.01', 'name' => 'Kecamatan Uji']);
        $admin = User::factory()->create(['role' => 'admin']);
        $district->delete();

        $this->actingAs($admin, 'api')
            ->postJson("/api/districts/{$district->id}/restore")
            ->assertOk()
            ->assertJsonPath('data.id', $district->id)
            ->assertJsonPath('data.code', '99.99.01');

        $this->assertNotSoftDeleted('districts', ['id' => $district->id]);
    }

    public function test_restore_data_aktif_atau_tidak_ada_dibalas_404(): void
    {
        $province = Province::create(['code' => 'ACEH', 'name' => 'Aceh']);
        $city = City::create(['province_id' => $province->id, 'code' => '11.71', 'name' => 'Kota Banda Aceh']);
        $district = District::create(['city_id' => $city->id, 'code' => '11.71.01', 'name' => 'Baiturrahman']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin, 'api')
            ->postJson("/api/cities/{$city->id}/restore")
            ->assertNotFound()
            ->assertJson(['message' => 'Data not found.']);

        $this->actingAs($admin, 'api')
            ->postJson('/api/cities/99999/restore')
            ->assertNotFound()
            ->assertJson(['message' => 'Data not found.']);

        $this->actingAs($admin, 'api')
            ->postJson("/api/districts/{$district->id}/restore")
            ->assertNotFound()
            ->assertJson(['message' => 'Data not found.']);

        $this->actingAs($admin, 'api')
            ->postJson('/api/districts/99999/restore')
            ->assertNotFound()
            ->assertJson(['message' => 'Data not found.']);
    }

    public function test_restore_ditolak_409_jika_induk_masih_terhapus(): void
    {
        $province = Province::create(['code' => 'OLD', 'name' => 'Provinsi Lama']);
        $city = City::create(['province_id' => $province->id, 'code' => '98.98', 'name' => 'Kota Lama']);
        $district = District::create(['city_id' => $city->id, 'code' => '98.98.01', 'name' => 'Kecamatan Lama']);
        $admin = User::factory()->create(['role' => 'admin']);

        $district->delete();
        $city->delete();
        $province->delete();

        $this->actingAs($admin, 'api')
            ->postJson("/api/cities/{$city->id}/restore")
            ->assertStatus(409)
            ->assertJson(['message' => 'Province is deleted.']);

        $this->actingAs($admin, 'api')
            ->postJson("/api/districts/{$district->id}/restore")
            ->assertStatus(409)
            ->assertJson(['message' => 'City is deleted.']);

        $this->assertSoftDeleted('cities', ['id' => $city->id]);
        $this->assertSoftDeleted('districts', ['id' => $district->id]);
    }
}
