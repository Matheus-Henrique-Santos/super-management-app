@extends('site.layouts.app')

@section('titulo', 'Novo pedido de compra')

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Novo pedido de compra</h1>
    </div>

    <div class="informacao-pagina">
        <p><a href="{{ route('purchase-orders.index') }}">&larr; Pedidos de compra</a></p>

        <livewire:purchase-orders.purchase-order-editor />
    </div>
</div>
@endsection
