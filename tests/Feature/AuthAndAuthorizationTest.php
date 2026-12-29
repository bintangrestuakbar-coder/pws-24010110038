<?php

use App\Models\Province;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('seeds admin and regular user accounts with hashed passwords', function () {
    $this->seed(UserSeeder::class);

    $admin = User::where('email', 'admin@example.com')->first();
    $user = User::where('email', 'user@example.com')->first();

    expect($admin)->not->toBeNull()
        ->and($admin->role)->toBe('admin')
        ->and($admin->isAdmin())->toBeTrue()
        ->and($admin->password)->toStartWith('$2y$');

    expect($user)->not->toBeNull()
        ->and($user->role)->toBe('user')
        ->and($user->isAdmin())->toBeFalse()
        ->and($user->password)->toStartWith('$2y$');
});

it('returns 401 for unauthenticated requests to protected endpoints even without Accept header', function () {
    $this->get('/api/provinces')
        ->assertUnauthorized()
        ->assertJson(['message' => 'Unauthenticated.']);

    $this->getJson('/api/auth/me')
        ->assertUnauthorized()
        ->assertJson(['message' => 'Unauthenticated.']);
});

it('returns identical 401 message for invalid password and unregistered email', function () {
    $this->seed(UserSeeder::class);

    $this->postJson('/api/auth/login', [
        'email' => 'user@example.com',
        'password' => 'wrong-password',
    ])->assertUnauthorized()
        ->assertExactJson(['message' => 'Invalid credentials.']);

    $this->postJson('/api/auth/login', [
        'email' => 'unknown@example.com',
        'password' => 'user123',
    ])->assertUnauthorized()
        ->assertExactJson(['message' => 'Invalid credentials.']);
});

it('logs in user and allows reading me and provinces but forbids writing provinces', function () {
    $this->seed(UserSeeder::class);
    $province = Province::create(['code' => 'ACEH', 'name' => 'Aceh']);

    $login = $this->postJson('/api/auth/login', [
        'email' => 'user@example.com',
        'password' => 'user123',
    ]);

    $login->assertOk()
        ->assertJsonStructure(['access_token', 'token_type', 'expires_in'])
        ->assertJsonPath('token_type', 'bearer')
        ->assertJsonPath('expires_in', 3600);

    $token = $login->json('access_token');

    $this->withToken($token)
        ->getJson('/api/auth/me')
        ->assertOk()
        ->assertJsonPath('data.email', 'user@example.com')
        ->assertJsonPath('data.role', 'user');

    $this->withToken($token)
        ->getJson('/api/provinces')
        ->assertOk();

    $this->withToken($token)
        ->getJson("/api/provinces/{$province->id}")
        ->assertOk();

    $this->withToken($token)
        ->postJson('/api/provinces', ['code' => 'BLI', 'name' => 'Bali'])
        ->assertForbidden()
        ->assertJson(['message' => 'This action is unauthorized.']);

    $this->withToken($token)
        ->patchJson("/api/provinces/{$province->id}", ['name' => 'Aceh Updated'])
        ->assertForbidden();

    $this->withToken($token)
        ->deleteJson("/api/provinces/{$province->id}")
        ->assertForbidden();
});

it('allows admin to create, update, and delete provinces', function () {
    $this->seed(UserSeeder::class);

    $token = $this->postJson('/api/auth/login', [
        'email' => 'admin@example.com',
        'password' => 'admin123',
    ])->assertOk()->json('access_token');

    $created = $this->withToken($token)
        ->postJson('/api/provinces', ['code' => 'BLI', 'name' => 'Bali'])
        ->assertCreated()
        ->assertJsonPath('data.code', 'BLI');

    $provinceId = $created->json('data.id');

    $this->withToken($token)
        ->patchJson("/api/provinces/{$provinceId}", ['name' => 'Pulau Bali'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Pulau Bali');

    $this->withToken($token)
        ->deleteJson("/api/provinces/{$provinceId}")
        ->assertNoContent();
});

it('refreshes JWT token and blacklists the old token', function () {
    $this->seed(UserSeeder::class);

    $oldToken = $this->postJson('/api/auth/login', [
        'email' => 'admin@example.com',
        'password' => 'admin123',
    ])->assertOk()->json('access_token');

    $refresh = $this->withToken($oldToken)
        ->postJson('/api/auth/refresh')
        ->assertOk()
        ->assertJsonStructure(['access_token', 'token_type', 'expires_in']);

    $newToken = $refresh->json('access_token');
    expect($newToken)->not->toBe($oldToken);

    auth('api')->unsetToken();
    auth()->forgetGuards();

    $this->withToken($oldToken)
        ->getJson('/api/auth/me')
        ->assertUnauthorized();

    auth('api')->unsetToken();
    auth()->forgetGuards();

    $this->withToken($newToken)
        ->getJson('/api/auth/me')
        ->assertOk()
        ->assertJsonPath('data.email', 'admin@example.com');
});

it('logs out user and invalidates the token', function () {
    $this->seed(UserSeeder::class);

    $token = $this->postJson('/api/auth/login', [
        'email' => 'user@example.com',
        'password' => 'user123',
    ])->assertOk()->json('access_token');

    $this->withToken($token)
        ->postJson('/api/auth/logout')
        ->assertNoContent();

    $this->withToken($token)
        ->getJson('/api/auth/me')
        ->assertUnauthorized();
});

it('rate limits login attempts after 5 requests per minute', function () {
    $this->seed(UserSeeder::class);

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/auth/login', [
            'email' => 'user@example.com',
            'password' => 'wrong-password',
        ])->assertUnauthorized();
    }

    $this->postJson('/api/auth/login', [
        'email' => 'user@example.com',
        'password' => 'wrong-password',
    ])->assertTooManyRequests();
});
