<?php

/*
| A draft order already counts as "on its way" for the replenishment: if nobody sends it, the
| stock never comes. The notice is a banner with the count, why it matters and the way to the drafts.
*/

it('shows nothing without drafts', function () {
    $this->blade('<x-draft-orders-notice :count="0" />')->assertDontSee('rascunho');
});

it('shows one draft as a banner with the reason and the way to it', function () {
    $this->blade('<x-draft-orders-notice :count="1" />')
        ->assertSee('data-draft-notice', false)
        ->assertSee('<strong>1 pedido em rascunho ainda não foi enviado ao fornecedor.</strong>', false)
        ->assertSee('A reposição já conta os itens dele como a caminho.')
        ->assertSee('class="aviso-rascunhos-acao" href="'.e(route('purchase-orders.index', ['situacao' => 'draft'])).'"', false)
        ->assertSee('Ver rascunhos');
});

it('counts several drafts', function () {
    $this->blade('<x-draft-orders-notice :count="3" />')
        ->assertSee('3 pedidos em rascunho ainda não foram enviados ao fornecedor.')
        ->assertSee('A reposição já conta os itens deles como a caminho.');
});
