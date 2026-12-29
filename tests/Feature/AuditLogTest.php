<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\District;
use App\Models\Province;
use App\Models\User;
use Database\Seeders\CitySeeder;
use Database\Seeders\DistrictSeeder;
use Database\Seeders\ProvinceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    private string $auditLogPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->auditLogPath = storage_path('logs/test-audit.log');
    }

    protected function tearDown(): void
    {
        @unlink($this->auditLogPath);

        parent::tearDown();
    }

    public function test_tambah_province_mencatat_audit_log_created_tanpa_id_dan_timestamp(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $log = $this->captureLog('audit');

        $response = $this->actingAs($admin, 'api')
            ->postJson('/api/provinces', ['code' => 'BLI', 'name' => 'Bali'])
            ->assertCreated();

        $lines = $this->logLines($log);

        $this->assertCount(1, $lines);
        $this->assertSame('province.created', $lines[0]['message']);
        $this->assertSame($admin->id, $lines[0]['context']['user_id']);
        $this->assertSame($response->json('data.id'), $lines[0]['context']['id']);
        $this->assertSame([
            'code' => ['old' => null, 'new' => 'BLI'],
            'name' => ['old' => null, 'new' => 'Bali'],
        ], $lines[0]['context']['changes']);
        $this->assertSame($response->headers->get('X-Request-Id'), $lines[0]['extra']['request_id']);
    }

    public function test_perubahan_city_tercatat_di_audit_log_hanya_kolom_berubah(): void
    {
        $province = Province::create(['code' => 'NTB', 'name' => 'Nusa Tenggara Barat']);
        $city = City::create(['province_id' => $province->id, 'code' => '52.71', 'name' => 'Mataram']);
        $operator = User::factory()->create(['role' => 'operator']);
        $log = $this->captureLog('audit');

        $response = $this->actingAs($operator, 'api')
            ->patchJson("/api/cities/{$city->id}", ['name' => 'Kota Mataram'])
            ->assertOk();

        $lines = $this->logLines($log);

        $this->assertCount(1, $lines);
        $this->assertSame('city.updated', $lines[0]['message']);
        $this->assertSame($operator->id, $lines[0]['context']['user_id']);
        $this->assertSame($city->id, $lines[0]['context']['id']);
        $this->assertSame([
            'name' => ['old' => 'Mataram', 'new' => 'Kota Mataram'],
        ], $lines[0]['context']['changes']);
        $this->assertSame($response->headers->get('X-Request-Id'), $lines[0]['extra']['request_id']);
    }

    public function test_hapus_district_mencatat_audit_log_deleted_dengan_new_null(): void
    {
        $province = Province::create(['code' => 'NTB', 'name' => 'Nusa Tenggara Barat']);
        $city = City::create(['province_id' => $province->id, 'code' => '52.71', 'name' => 'Kota Mataram']);
        $district = District::create(['city_id' => $city->id, 'code' => '52.71.05', 'name' => 'Selaparang']);
        $operator = User::factory()->create(['role' => 'operator']);
        $log = $this->captureLog('audit');

        $this->actingAs($operator, 'api')
            ->deleteJson("/api/districts/{$district->id}")
            ->assertNoContent();

        $lines = $this->logLines($log);

        $this->assertCount(1, $lines);
        $this->assertSame('district.deleted', $lines[0]['message']);
        $this->assertSame($operator->id, $lines[0]['context']['user_id']);
        $this->assertSame($district->id, $lines[0]['context']['id']);
        $this->assertSame([
            'city_id' => ['old' => $city->id, 'new' => null],
            'code' => ['old' => '52.71.05', 'new' => null],
            'name' => ['old' => 'Selaparang', 'new' => null],
        ], $lines[0]['context']['changes']);
    }

    public function test_restore_city_dan_district_mencatat_tepat_satu_baris_restored(): void
    {
        $province = Province::create(['code' => 'NTB', 'name' => 'Nusa Tenggara Barat']);
        $city = City::create(['province_id' => $province->id, 'code' => '52.71', 'name' => 'Kota Mataram']);
        $district = District::create(['city_id' => $city->id, 'code' => '52.71.05', 'name' => 'Selaparang']);
        $admin = User::factory()->create(['role' => 'admin']);

        $district->delete();
        $city->delete();

        $log = $this->captureLog('audit');

        $this->actingAs($admin, 'api')
            ->postJson("/api/cities/{$city->id}/restore")
            ->assertOk();

        $this->actingAs($admin, 'api')
            ->postJson("/api/districts/{$district->id}/restore")
            ->assertOk();

        $lines = $this->logLines($log);

        $this->assertCount(2, $lines);
        $this->assertSame('city.restored', $lines[0]['message']);
        $this->assertSame([
            'province_id' => ['old' => null, 'new' => $province->id],
            'code' => ['old' => null, 'new' => '52.71'],
            'name' => ['old' => null, 'new' => 'Kota Mataram'],
        ], $lines[0]['context']['changes']);

        $this->assertSame('district.restored', $lines[1]['message']);
        $this->assertSame([
            'city_id' => ['old' => null, 'new' => $city->id],
            'code' => ['old' => null, 'new' => '52.71.05'],
            'name' => ['old' => null, 'new' => 'Selaparang'],
        ], $lines[1]['context']['changes']);
    }

    public function test_request_ditolak_tidak_menulis_audit_log(): void
    {
        $province = Province::create(['code' => 'NTB', 'name' => 'Nusa Tenggara Barat']);
        $city = City::create(['province_id' => $province->id, 'code' => '52.71', 'name' => 'Kota Mataram']);
        District::create(['city_id' => $city->id, 'code' => '52.71.05', 'name' => 'Selaparang']);

        $user = User::factory()->create(['role' => 'user']);
        $admin = User::factory()->create(['role' => 'admin']);

        $log = $this->captureLog('audit');

        $this->actingAs($user, 'api')
            ->postJson('/api/cities', ['province_id' => $province->id, 'code' => '99.99', 'name' => 'Ditolak'])
            ->assertForbidden();

        $this->actingAs($admin, 'api')
            ->deleteJson("/api/cities/{$city->id}")
            ->assertStatus(409);

        $this->actingAs($admin, 'api')
            ->postJson('/api/cities', [])
            ->assertUnprocessable();

        $this->assertCount(0, $this->logLines($log));
    }

    public function test_seeder_tidak_menulis_audit_log(): void
    {
        $log = $this->captureLog('audit');

        $this->seed(ProvinceSeeder::class);
        $this->seed(CitySeeder::class);
        $this->seed(DistrictSeeder::class);

        $this->assertCount(0, $this->logLines($log));
    }

    public function test_perubahan_tanpa_user_login_mencatat_user_id_null(): void
    {
        $log = $this->captureLog('audit');

        $province = Province::create(['code' => 'JKT', 'name' => 'DKI Jakarta']);

        $lines = $this->logLines($log);

        $this->assertCount(1, $lines);
        $this->assertSame('province.created', $lines[0]['message']);
        $this->assertNull($lines[0]['context']['user_id']);
        $this->assertSame($province->id, $lines[0]['context']['id']);
    }
}
