@extends('site.layouts.app')

@section('titulo', 'Pedidos de compra')

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Pedidos de compra</h1>
    </div>

    <div class="informacao-pagina">
        <livewire:purchase-orders.purchase-order-table />
    </div>
</div>
@endsection
