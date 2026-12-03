@extends('site.layouts.app')

@section('titulo', 'Pedido '.$order->code())

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Pedido {{ $order->code() }}</h1>
    </div>

    <div class="informacao-pagina">
        <p><a href="{{ route('purchase-orders.index') }}">&larr; Pedidos de compra</a></p>

        <livewire:purchase-orders.purchase-order-detail :order="$order" />
    </div>
</div>
@endsection
