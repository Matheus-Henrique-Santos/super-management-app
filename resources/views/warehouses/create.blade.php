@extends('site.layouts.app')

@section('titulo', 'Nova filial')

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Nova filial</h1>
    </div>

    <div class="informacao-pagina">
        <p><a href="{{ route('warehouses.index') }}">&larr; Filiais</a></p>

        <livewire:warehouses.warehouse-editor />
    </div>
</div>
@endsection
