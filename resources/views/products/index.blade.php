@extends('site.layouts.app')

@section('titulo', 'Produtos')

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Produtos</h1>
    </div>

    <div class="informacao-pagina">
        @if (session('status'))
            <div class="alerta-sucesso" role="status">{{ session('status') }}</div>
        @endif

        <livewire:products.product-table />
    </div>
</div>
@endsection
