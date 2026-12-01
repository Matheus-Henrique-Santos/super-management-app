<?php

use App\Http\Requests\Auth\LoginRequest;
use App\Models\Tenant;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create(['email' => 'ana@example.com']);
});

it('renders the login page', function () {
    $this->get(route('login'))->assertOk()->assertViewIs('auth.login');
});

it('signs in with valid credentials', function () {
    $this->post(route('login.store'), ['email' => ' Ana@Example.com ', 'password' => 'password'])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasNoErrors();

    $this->assertAuthenticatedAs($this->user);
});

it('rejects a wrong password with a generic message', function () {
    $this->from(route('login'))
        ->post(route('login.store'), ['email' => 'ana@example.com', 'password' => 'errada'])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => 'E-mail ou senha incorretos.']);

    $this->assertGuest();
});

it('locks the e-mail out after too many failed attempts', function () {
    foreach (range(1, LoginRequest::MAX_ATTEMPTS) as $attempt) {
        $this->post(route('login.store'), ['email' => 'ana@example.com', 'password' => 'errada']);
    }

    $this->post(route('login.store'), ['email' => 'ana@example.com', 'password' => 'password'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
    expect(session('errors')->first('email'))->toContain('Muitas tentativas');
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
