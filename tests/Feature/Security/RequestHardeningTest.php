<?php

use App\Providers\AppServiceProvider;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
| Login is already locked per account + IP (LoginRequest). These cover the
| address-wide limit and where that address comes from behind a proxy.
*/

function trustProxies(string $value): void
{
    config(['app.trusted_proxies' => $value]);
    TrustProxies::at(AppServiceProvider::trustedProxies());
}

it('limits login attempts per address, across different accounts', function () {
    foreach (range(1, AppServiceProvider::LOGIN_ATTEMPTS_PER_IP) as $attempt) {
        $this->post(route('login.store'), ['login' => "conta{$attempt}@example.com", 'password' => 'errada'])
            ->assertRedirect();
    }

    $this->post(route('login.store'), ['login' => 'mais-uma@example.com', 'password' => 'errada'])
        ->assertTooManyRequests();

    // Another address is not affected.
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
        ->post(route('login.store'), ['login' => 'outra@example.com', 'password' => 'errada'])
        ->assertRedirect();
});

it('reads TRUSTED_PROXIES as none, any or a list', function (string $value, array|string $expected) {
    config(['app.trusted_proxies' => $value]);

    expect(AppServiceProvider::trustedProxies())->toBe($expected);
})->with([
    'empty' => ['', []],
    'any' => [' * ', '*'],
    'list' => ['10.0.0.1, 172.16.0.0/12,', ['10.0.0.1', '172.16.0.0/12']],
]);

it('uses the forwarded client address only behind a trusted proxy', function () {
    Route::get('/_test/ip', fn (Request $request) => $request->ip());

    $viaProxy = ['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9'];

    trustProxies('');
    $this->withServerVariables($viaProxy)->get('/_test/ip')->assertSeeText('10.0.0.1');

    trustProxies('10.0.0.1');
    $this->withServerVariables($viaProxy)->get('/_test/ip')->assertSeeText('203.0.113.9');

    // A forged header from an untrusted address is ignored.
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9'])
        ->get('/_test/ip')->assertSeeText('198.51.100.7');

    trustProxies('');
});
