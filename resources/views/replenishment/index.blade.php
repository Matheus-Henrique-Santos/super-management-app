@extends('site.layouts.app')

@section('titulo', 'Reposição')

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Reposição</h1>
    </div>

    <div class="informacao-pagina">
        <livewire:replenishment.reorder-board />
    </div>
</div>
@endsection
