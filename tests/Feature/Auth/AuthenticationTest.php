<?php

use App\Http\Requests\Auth\LoginRequest;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

beforeEach(function () {
    $this->user = User::factory()->create(['email' => 'ana@example.com']);
});

it('renders the login page', function () {
    $this->get(route('login'))->assertOk()->assertViewIs('auth.login');
});

it('signs in with valid credentials', function () {
    $this->post(route('login.store'), ['login' => ' Ana@Example.com ', 'password' => 'password'])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasNoErrors();

    $this->assertAuthenticatedAs($this->user);
});

it('rejects a wrong password with a generic message', function () {
    $this->from(route('login'))
        ->post(route('login.store'), ['login' => 'ana@example.com', 'password' => 'errada'])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['login' => 'Usuário, e-mail ou senha incorretos.']);

    $this->assertGuest();
});

it('locks the e-mail out after too many failed attempts', function () {
    foreach (range(1, LoginRequest::MAX_ATTEMPTS) as $attempt) {
        $this->post(route('login.store'), ['login' => 'ana@example.com', 'password' => 'errada']);
    }

    $this->post(route('login.store'), ['login' => 'ana@example.com', 'password' => 'password'])
        ->assertSessionHasErrors('login');

    $this->assertGuest();
    expect(session('errors')->first('login'))->toContain('Muitas tentativas');
});

it('signs in with the user name, without regard to case', function () {
    $this->user->forceFill(['username' => 'AnaSouza'])->save();

    $this->post(route('login.store'), ['login' => ' anasouza ', 'password' => 'password'])
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($this->user);
});

it('rejects an unknown user name with the same generic message', function () {
    $this->from(route('login'))
        ->post(route('login.store'), ['login' => 'ninguem', 'password' => 'password'])
        ->assertSessionHasErrors(['login' => 'Usuário, e-mail ou senha incorretos.']);

    $this->assertGuest();
});

it('does not let two users share a user name in different case', function () {
    $this->user->forceFill(['username' => 'AnaSouza'])->save();

    expect(fn () => User::factory()->create()->forceFill(['username' => 'anasouza'])->save())
        ->toThrow(UniqueConstraintViolationException::class);
});

it('signs out and invalidates the session', function () {
    $this->actingAs($this->user)
        ->post(route('logout'))
        ->assertRedirect(route('site.index'));

    $this->assertGuest();
});

it('keeps guests out of the panel and signed in users out of the guest pages', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));

    $this->actingAs($this->user);
    $this->get(route('login'))->assertRedirect(route('dashboard'));
    $this->get(route('register'))->assertRedirect(route('dashboard'));
});

it('shows only the signed in user company on the panel', function () {
    $other = Tenant::factory()->create(['name' => 'Concorrente Ltda']);
    User::factory()->for($other)->count(2)->create();

    $this->actingAs($this->user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee($this->user->tenant->name)
        ->assertSee('1 pessoa')
        ->assertDontSee('Concorrente Ltda');
});

it('links to login and sign up on the public menu', function () {
    $this->get(route('site.index'))
        ->assertSee(route('login'), escape: false)
        ->assertSee(route('register'), escape: false);
});
