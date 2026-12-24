<?php

use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->tempLogDir = sys_get_temp_dir().'/webservice-api-log-'.uniqid();
    mkdir($this->tempLogDir, 0777, true);

    config()->set('logging.channels.api.path', $this->tempLogDir.'/api.log');
    Log::forgetChannel('api');
    Context::flush();
});

afterEach(function () {
    Log::forgetChannel('api');
    Context::flush();

    foreach (glob($this->tempLogDir.'/*') ?: [] as $file) {
        @unlink($file);
    }

    @rmdir($this->tempLogDir);
});

/**
 * @return array<int, array<string, mixed>>
 */
function readApiLogEntries(string $dir): array
{
    $files = glob($dir.'/api-*.log') ?: [];

    if ($files === []) {
        return [];
    }

    $lines = file($files[0], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

    return array_map(
        fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR),
        $lines
    );
}

it('logs successful login as INFO JSON with redacted password, no access_token, and matching request id', function () {
    $this->seed(UserSeeder::class);
    $admin = User::where('email', 'admin@example.com')->firstOrFail();

    $response = $this->postJson('/api/auth/login', [
        'email' => 'admin@example.com',
        'password' => 'admin123',
    ]);

    $response->assertOk();
    $requestId = $response->headers->get('X-Request-Id');
    $accessToken = $response->json('access_token');

    expect($requestId)->toBeUuid();

    $entries = readApiLogEntries($this->tempLogDir);
    expect($entries)->toHaveCount(1);

    $entry = $entries[0];
    $rawLog = json_encode($entry);

    expect($entry['level_name'])->toBe('INFO')
        ->and($entry['message'])->toBe('POST /api/auth/login 200')
        ->and($entry['context']['method'])->toBe('POST')
        ->and($entry['context']['status'])->toBe(200)
        ->and($entry['context']['user_id'])->toBe($admin->id)
        ->and($entry['context']['input']['email'])->toBe('admin@example.com')
        ->and($entry['context']['input']['password'])->toBe('[REDACTED]')
        ->and($entry['context'])->not->toHaveKey('response')
        ->and($entry['extra']['request_id'])->toBe($requestId)
        ->and($rawLog)->not->toContain('admin123')
        ->and($rawLog)->not->toContain($accessToken);
});

it('logs validation failure as WARNING and redacts sensitive keys case-insensitively including nested arrays', function () {
    $response = $this->postJson('/api/auth/login', [
        'email' => 'admin@example.com',
        'Password' => 'secret-pass',
        'nested' => [
            'API_Key' => 'my-api-key',
            'safe' => 'value',
        ],
    ]);

    $response->assertUnprocessable();

    $entries = readApiLogEntries($this->tempLogDir);
    expect($entries)->toHaveCount(1);

    $entry = $entries[0];
    expect($entry['level_name'])->toBe('WARNING')
        ->and($entry['context']['status'])->toBe(422)
        ->and($entry['context']['input']['Password'])->toBe('[REDACTED]')
        ->and($entry['context']['input']['nested']['API_Key'])->toBe('[REDACTED]')
        ->and($entry['context']['input']['nested']['safe'])->toBe('value')
        ->and($entry['context'])->toHaveKey('response');
});

it('logs authenticated GET /api/auth/me with user_id', function () {
    $this->seed(UserSeeder::class);
    $user = User::where('email', 'user@example.com')->firstOrFail();

    $token = $this->postJson('/api/auth/login', [
        'email' => 'user@example.com',
        'password' => 'user123',
    ])->assertOk()->json('access_token');

    $this->withToken($token)
        ->getJson('/api/auth/me')
        ->assertOk();

    $entries = readApiLogEntries($this->tempLogDir);
    $meEntry = $entries[1];

    expect($meEntry['level_name'])->toBe('INFO')
        ->and($meEntry['message'])->toBe('GET /api/auth/me 200')
        ->and($meEntry['context']['user_id'])->toBe($user->id);
});

it('logs unauthenticated GET /api/provinces as WARNING with null user_id and response message', function () {
    $this->get('/api/provinces')
        ->assertUnauthorized();

    $entries = readApiLogEntries($this->tempLogDir);
    expect($entries)->toHaveCount(1);

    $entry = $entries[0];
    expect($entry['level_name'])->toBe('WARNING')
        ->and($entry['context']['status'])->toBe(401)
        ->and($entry['context']['user_id'])->toBeNull()
        ->and($entry['context']['response']['message'])->toBe('Unauthenticated.');
});

it('logs requests to nonexistent API endpoints (404)', function () {
    $response = $this->get('/api/tes');

    $response->assertNotFound();

    $entries = readApiLogEntries($this->tempLogDir);
    expect($entries)->toHaveCount(1);

    $entry = $entries[0];
    expect($entry['level_name'])->toBe('WARNING')
        ->and($entry['message'])->toBe('GET /api/tes 404')
        ->and($entry['context']['response']['message'])->toBe('Endpoint not found.')
        ->and($entry['extra']['request_id'])->toBe($response->headers->get('X-Request-Id'));
});

it('logs forbidden POST /api/provinces as WARNING with input', function () {
    $this->seed(UserSeeder::class);

    $token = $this->postJson('/api/auth/login', [
        'email' => 'user@example.com',
        'password' => 'user123',
    ])->assertOk()->json('access_token');

    $this->withToken($token)
        ->postJson('/api/provinces', ['code' => 'BLI', 'name' => 'Bali'])
        ->assertForbidden();

    $entries = readApiLogEntries($this->tempLogDir);
    $entry = $entries[1];

    expect($entry['level_name'])->toBe('WARNING')
        ->and($entry['message'])->toBe('POST /api/provinces 403')
        ->and($entry['context']['input'])->toBe(['code' => 'BLI', 'name' => 'Bali'])
        ->and($entry['context']['response']['message'])->toBe('This action is unauthorized.');
});

it('logs server errors (5xx) as ERROR without response body', function () {
    Route::get('/api/test-server-error', fn () => response()->json(['message' => 'Boom'], 500));

    $response = $this->getJson('/api/test-server-error');

    $response->assertInternalServerError();

    $entries = readApiLogEntries($this->tempLogDir);
    expect($entries)->toHaveCount(1);

    $entry = $entries[0];
    expect($entry['level_name'])->toBe('ERROR')
        ->and($entry['message'])->toBe('GET /api/test-server-error 500')
        ->and($entry['context'])->not->toHaveKey('response')
        ->and($entry['extra']['request_id'])->toBe($response->headers->get('X-Request-Id'));
});

it('does not log non-API requests or set X-Request-Id on them', function () {
    $response = $this->get('/');

    expect($response->headers->get('X-Request-Id'))->toBeNull()
        ->and(readApiLogEntries($this->tempLogDir))->toBe([]);
});
