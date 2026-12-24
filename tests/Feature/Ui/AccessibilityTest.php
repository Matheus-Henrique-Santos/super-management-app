<?php

use App\Livewire\Suppliers\SupplierEditor;
use App\Livewire\Suppliers\SupplierTable;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Support\FieldError;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->owner = User::factory()->for($this->tenant)->owner()->create(['name' => "Olga D'Ávila"]);
});

it('builds stable error ids from validation keys', function () {
    expect(FieldError::id('form.name'))->toBe('erro-form-name')
        ->and(FieldError::id('form.lines.0.quantity'))->toBe('erro-form-lines-0-quantity')
        ->and(FieldError::id('abilities.*'))->toBe('erro-abilities');
});

it('ties every field error in the views to an id the field points to', function () {
    $problems = [];

    foreach (File::allFiles(resource_path('views')) as $file) {
        $view = $file->getContents();

        foreach (preg_split('/\R/', $view) as $number => $line) {
            if (str_contains($line, 'class="erro-campo"') && ! str_contains($line, 'FieldError::id(')) {
                $problems[] = $file->getRelativePathname().':'.($number + 1).' error message without id';
            }
        }

        preg_match_all('/@invalid\((.+?)\)(?=[\s>])/', $view, $fields);

        foreach ($fields[1] as $key) {
            if (! str_contains($view, "FieldError::id({$key})")) {
                $problems[] = $file->getRelativePathname()." field {$key} points to a missing error";
            }
        }
    }

    expect($problems)->toBe([]);
});

it('keeps every table inside a box that scrolls with the keyboard', function () {
    $loose = collect(File::allFiles(resource_path('views')))
        ->filter(fn ($file) => substr_count($file->getContents(), '<table') !== substr_count($file->getContents(), '<x-table-scroll '))
        ->map(fn ($file) => $file->getRelativePathname())
        ->values()->all();

    expect($loose)->toBe([]);
});

it('pages a list in Portuguese with the pagination of the app', function () {
    Supplier::factory()->for($this->tenant)->count(SupplierTable::PER_PAGE + 1)->create();

    Livewire::actingAs($this->owner)->test(SupplierTable::class)
        ->assertSeeHtml('<nav class="paginacao" aria-label="Paginação">')
        ->assertSee('Mostrando 1–15 de 16')
        ->assertSee('Próxima')
        ->assertDontSee('Showing')
        ->call('nextPage')
        ->assertSee('Mostrando 16–16 de 16')
        ->assertSeeHtml('<span aria-current="page">2</span>');
});

it('never falls back to the pagination of the framework, in English and without styles here', function () {
    $fallbacks = collect(File::allFiles(resource_path('views')))
        ->filter(fn ($file) => str_contains($file->getContents(), '->links()'))
        ->map(fn ($file) => $file->getRelativePathname())
        ->values()->all();

    expect($fallbacks)->toBe([]);
});

it('marks the login field invalid and links it to its message', function () {
    $this->followingRedirects()
        ->from(route('login'))
        ->post(route('login.store'), ['login' => 'ninguem@example.com', 'password' => 'errada'])
        ->assertOk()
        ->assertSee('<label for="login">E-mail ou usuário</label>', escape: false)
        ->assertSee('aria-invalid="true" aria-describedby="erro-login"', escape: false)
        ->assertSee('id="erro-login"', escape: false);
});

it('labels every field of the sign-up and contact forms', function () {
    $this->get(route('register'))->assertOk()->assertSeeInOrder([
        '<label for="company_name">', 'id="company_name"',
        '<label for="cnpj">', 'id="cnpj"',
        '<label for="name">', 'id="name"',
        '<label for="email">', 'id="email"',
        '<label for="password">', 'id="password"',
        '<label for="password_confirmation">', 'id="password_confirmation"',
    ], escape: false);

    foreach ([route('site.index'), route('site.contato')] as $page) {
        $html = $this->get($page)->assertOk();

        foreach (['name', 'phone', 'email', 'reason', 'message'] as $field) {
            $html->assertSee("<label for=\"contato-{$field}\" class=\"sr-only\">", escape: false)
                ->assertSee("id=\"contato-{$field}\"", escape: false);
        }
    }
});

it('leaves valid fields without aria-invalid', function () {
    $this->get(route('login'))->assertOk()->assertDontSee('aria-invalid', escape: false);
});

it('marks invalid fields in Livewire forms', function () {
    Livewire::actingAs($this->owner)->test(SupplierEditor::class)
        ->set('form.name', '')
        ->call('save')
        ->assertHasErrors('form.name')
        ->assertSeeHtml('aria-invalid="true" aria-describedby="erro-form-name"')
        ->assertSeeHtml('id="erro-form-name"');
});

it('shows the current section in the menu', function () {
    $current = fn (string $url): string => '#href="'.preg_quote($url, '#').'"\s+aria-current="page"#';

    $products = $this->actingAs($this->owner)->get(route('products.index'))
        ->assertOk()
        ->assertSee('<nav class="menu" aria-label="Menu principal">', escape: false)
        ->getContent();

    expect($products)->toMatch($current(route('products.index')))
        ->not->toMatch($current(route('dashboard')))
        ->and(substr_count($products, 'aria-current="page"'))->toBe(1);

    $tokens = $this->actingAs($this->owner)->get(route('team.tokens.index'))->assertOk()->getContent();

    expect($tokens)->toMatch($current(route('team.index')));
});

it('asks before destructive team actions without putting names in scripts', function () {
    $member = User::factory()->for($this->tenant)->operator()->create(['name' => "Rui');alert('x"]);

    $this->actingAs($this->owner)->get(route('team.index'))
        ->assertOk()
        ->assertSee('class="botao-perigo" data-confirm="Remover Rui&#039;);alert(&#039;x da equipe?', escape: false)
        ->assertDontSee('onclick', escape: false);

    $this->actingAs($this->owner)->get(route('team.tokens.index'))
        ->assertOk()
        ->assertSee('<label for="token-name">Nome do token</label>', escape: false)
        ->assertSee('<label for="token-expiry">Validade</label>', escape: false);
});

it('has the notice in Portuguese for a session that expired while the page was open', function () {
    $this->actingAs($this->owner)->get(route('purchase-orders.index'))
        ->assertOk()
        ->assertSee('<div id="session-expired" class="sessao-expirada" role="alert" hidden>', false)
        ->assertSee('Esta página expirou.')
        ->assertSee('js/session-expired.js');
});
