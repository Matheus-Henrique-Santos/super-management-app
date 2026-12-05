<?php

use App\Actions\Tenancy\RegisterTenant;
use App\Enums\TenantRole;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;

function registration(array $overrides = []): array
{
    return array_merge([
        'company_name' => 'Mercadinho Bom Preço',
        'cnpj' => '',
        'name' => 'Ana Lima',
        'email' => 'ana@example.com',
        'password' => 'senha-forte-123',
        'password_confirmation' => 'senha-forte-123',
    ], $overrides);
}

it('renders the sign up page', function () {
    $this->get(route('register'))
        ->assertOk()
        ->assertViewIs('auth.register')
        ->assertSee(route('register.store'), escape: false);
});

it('creates the company and its owner, then signs the owner in', function () {
    Event::fake([Registered::class]);

    $this->post(route('register.store'), registration())
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasNoErrors();

    $tenant = Tenant::sole();
    $owner = User::sole();

    expect($tenant->name)->toBe('Mercadinho Bom Preço')
        ->and($tenant->slug)->toBe('mercadinho-bom-preco')
        ->and($tenant->cnpj)->toBeNull()
        ->and($owner->tenant_id)->toBe($tenant->id)
        ->and($owner->email)->toBe('ana@example.com')
        ->and($owner->role)->toBe(TenantRole::Owner)
        ->and(Hash::check('senha-forte-123', $owner->password))->toBeTrue();

    $this->assertAuthenticatedAs($owner);
    Event::assertDispatched(Registered::class, fn (Registered $event) => $event->user->is($owner));

    $this->get(route('dashboard'))->assertOk()->assertSee('Mercadinho Bom Preço')->assertSee('Ana Lima');
});

it('stores the CNPJ as digits only', function () {
    $this->post(route('register.store'), registration(['cnpj' => '11.222.333/0001-81']))
        ->assertSessionHasNoErrors();

    expect(Tenant::sole()->cnpj)->toBe('11222333000181');
});

it('accepts an alphanumeric CNPJ and stores it uppercased without punctuation', function () {
    $this->post(route('register.store'), registration(['cnpj' => '12.abc.345/01de-35']))
        ->assertSessionHasNoErrors();

    expect(Tenant::sole()->cnpj)->toBe('12ABC34501DE35');
});

it('gives companies with the same name distinct slugs', function () {
    Tenant::factory()->create(['name' => 'Mercadinho Bom Preço']);

    $this->post(route('register.store'), registration())->assertSessionHasNoErrors();

    expect(Tenant::pluck('slug')->sort()->values()->all())
        ->toBe(['mercadinho-bom-preco', 'mercadinho-bom-preco-2']);
});

it('ignores a tenant_id smuggled into the sign up form', function () {
    $victim = Tenant::factory()->create();

    $this->post(route('register.store'), registration(['tenant_id' => $victim->id, 'role' => 'operator']))
        ->assertSessionHasNoErrors();

    expect(User::sole()->tenant_id)->not->toBe($victim->id)
        ->and(User::sole()->role)->toBe(TenantRole::Owner)
        ->and($victim->users()->count())->toBe(0);
});

it('rejects invalid sign ups without creating anything', function (array $overrides, string $field) {
    $this->from(route('register'))
        ->post(route('register.store'), registration($overrides))
        ->assertRedirect(route('register'))
        ->assertSessionHasErrors($field);

    expect(Tenant::count())->toBe(0)->and(User::count())->toBe(0);
})->with([
    'missing company' => [['company_name' => ''], 'company_name'],
    'missing owner name' => [['name' => ''], 'name'],
    'invalid e-mail' => [['email' => 'ana@'], 'email'],
    'short password' => [['password' => 'curta', 'password_confirmation' => 'curta'], 'password'],
    'password mismatch' => [['password_confirmation' => 'outra-senha-123'], 'password'],
    'cnpj with 13 digits' => [['cnpj' => '11.222.333/0001-8'], 'cnpj'],
    'cnpj with a wrong check digit' => [['cnpj' => '11.222.333/0001-82'], 'cnpj'],
    'cnpj with repeated digits' => [['cnpj' => '11.111.111/1111-11'], 'cnpj'],
]);

it('rejects an e-mail or CNPJ that is already registered', function () {
    $existing = Tenant::factory()->withCnpj('11222333000181')->create();
    User::factory()->for($existing)->create(['email' => 'ana@example.com']);

    $this->post(route('register.store'), registration(['email' => ' ANA@example.com ', 'cnpj' => '11222333000181']))
        ->assertSessionHasErrors(['email', 'cnpj']);

    expect(Tenant::count())->toBe(1);
});

it('rolls back the company when the owner cannot be created', function () {
    $existing = User::factory()->create(['email' => 'ana@example.com']);

    expect(fn () => app(RegisterTenant::class)->handle('Empresa Nova', null, 'Ana', 'ana@example.com', 'senha-forte-123'))
        ->toThrow(QueryException::class);

    expect(Tenant::count())->toBe(1)
        ->and(Tenant::sole()->is($existing->tenant))->toBeTrue();
});

it('throttles repeated sign ups from the same visitor', function () {
    foreach (range(1, 3) as $attempt) {
        $this->post(route('register.store'), registration(['email' => "ana{$attempt}@example.com"]));
        auth()->logout();
    }

    $this->post(route('register.store'), registration(['email' => 'ana4@example.com']))->assertTooManyRequests();

    expect(Tenant::count())->toBe(3);
});
