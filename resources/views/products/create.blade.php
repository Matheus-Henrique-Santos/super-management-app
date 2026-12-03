@extends('site.layouts.app')

@section('titulo', 'Novo produto')

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Novo produto</h1>
    </div>

    <div class="informacao-pagina">
        <p><a href="{{ route('products.index') }}">&larr; Produtos</a></p>

        <livewire:products.product-editor />
    </div>
</div>
@endsection
