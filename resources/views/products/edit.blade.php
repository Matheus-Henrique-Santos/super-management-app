@extends('site.layouts.app')

@section('titulo', 'Editar '.$product->name)

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Editar produto</h1>
    </div>

    <div class="informacao-pagina">
        <p><a href="{{ route('products.index') }}">&larr; Produtos</a></p>

        <livewire:products.product-editor :product="$product" />
    </div>
</div>
@endsection
