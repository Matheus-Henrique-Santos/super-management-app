<?php

it('renders public page', function (string $routeName, string $view) {
    $this->get(route($routeName))
        ->assertOk()
        ->assertViewIs($view)
        ->assertSee('Super Gestão');
})->with([
    'home' => ['site.index', 'site.principal'],
    'about' => ['site.sobre-nos', 'site.sobre-nos'],
    'contact' => ['site.contato', 'site.contato'],
]);

it('offers every contact reason on the forms', function (string $routeName) {
    $this->get(route($routeName))
        ->assertOk()
        ->assertSee(['value="duvida"', 'value="elogio"', 'value="reclamacao"'], escape: false)
        ->assertSee(route('site.contato.store'), escape: false);
})->with(['site.index', 'site.contato']);

it('renders the site 404 page for unknown routes', function () {
    $this->get('/rota-que-nao-existe')
        ->assertNotFound()
        ->assertSee('Página não encontrada')
        ->assertSee(route('site.index'), escape: false);
});

it('does not expose the legacy placeholder routes', function (string $uri) {
    $this->get($uri)->assertNotFound();
})->with([
    '/teste/1/2',
    '/clientes/login',
    '/clientes/fornecedores',
    '/clientes/produtos',
]);

it('answers the health check', function () {
    $this->get('/up')->assertOk();
});
