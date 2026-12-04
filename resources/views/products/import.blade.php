@extends('site.layouts.app')

@section('titulo', 'Importar produtos')

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Importar produtos</h1>
    </div>

    <div class="informacao-pagina">
        <livewire:products.product-importer />

        <p><a href="{{ route('products.index') }}">Voltar para produtos</a></p>
    </div>
</div>
@endsection
