@extends('site.layouts.app')

@section('titulo', 'Estoque')

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Estoque</h1>
    </div>

    <div class="informacao-pagina">
        <livewire:stock.stock-board />
    </div>
</div>
@endsection
