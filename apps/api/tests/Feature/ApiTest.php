<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

test('framework health check endpoint returns ok', function () {
    $this->get('/up')
        ->assertOk();
});

test('api health endpoint returns ok json', function () {
    $this->get('/api/health')
        ->assertOk()
        ->assertExactJson(['status' => 'ok']);
});

test('unknown api routes return 404 json without accept header', function () {
    $this->get('/api/does-not-exist')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonStructure(['message']);
});

test('authenticated user endpoint returns 401 json for guests', function () {
    $this->get('/api/user')
        ->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJson(['message' => 'Unauthenticated.']);
});

test('authenticated user endpoint returns the current user', function () {
    $user = User::factory()->create();

    Sanctum::actingAs($user);

    $this->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('id', $user->id)
        ->assertJsonPath('email', $user->email);
});

test('cors allows configured origin', function () {
    $this->withHeaders(['Origin' => 'http://localhost:3000'])
        ->get('/api/health')
        ->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000');

    $this->withHeaders([
        'Origin' => 'http://localhost:3000',
        'Access-Control-Request-Method' => 'GET',
    ])
        ->options('/api/health')
        ->assertNoContent()
        ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000');
});

test('cors rejects untrusted origins', function () {
    $this->withHeaders(['Origin' => 'https://evil.example'])
        ->get('/api/health')
        ->assertOk()
        ->assertHeaderMissing('Access-Control-Allow-Origin');

    $this->withHeaders([
        'Origin' => 'https://evil.example',
        'Access-Control-Request-Method' => 'GET',
    ])
        ->options('/api/health')
        ->assertHeaderMissing('Access-Control-Allow-Origin');
});
