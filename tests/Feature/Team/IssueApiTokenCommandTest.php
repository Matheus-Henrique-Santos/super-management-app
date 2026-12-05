<?php

use App\Models\Tenant;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

beforeEach(function () {
    $tenant = Tenant::factory()->create();
    $this->owner = User::factory()->for($tenant)->owner()->create(['email' => 'dona@example.com']);
    User::factory()->for($tenant)->manager()->create(['email' => 'gestor@example.com']);
});

it('issues a token for an owner and prints only the secret with --plain', function () {
    $this->artisan('api:token', ['email' => 'dona@example.com', '--ability' => ['catalog:read', 'stock:read'], '--name' => 'Smoke', '--days' => 30, '--plain' => true])
        ->expectsOutputToContain('|sg_')
        ->assertSuccessful();

    $token = PersonalAccessToken::query()->sole();

    expect($token->name)->toBe('Smoke')
        ->and($token->abilities)->toBe(['catalog:read', 'stock:read'])
        ->and($token->tokenable->is($this->owner))->toBeTrue()
        ->and($token->expires_at)->not->toBeNull();
});

it('refuses members who are not owners and unknown e-mails', function (string $email) {
    $this->artisan('api:token', ['email' => $email, '--ability' => ['catalog:read']])
        ->expectsOutputToContain('Nenhum proprietário')
        ->assertFailed();

    expect(PersonalAccessToken::query()->count())->toBe(0);
})->with(['gestor@example.com', 'ninguem@example.com']);

it('refuses missing, unknown or wildcard abilities', function (array $abilities) {
    $this->artisan('api:token', ['email' => 'dona@example.com', '--ability' => $abilities])
        ->assertExitCode(2);

    expect(PersonalAccessToken::query()->count())->toBe(0);
})->with([
    'none' => [[]],
    'unknown' => [['stock:write']],
    'wildcard' => [['*']],
]);
