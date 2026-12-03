@extends('site.layouts.app')

@section('titulo', 'Editar '.$warehouse->code)

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Editar filial {{ $warehouse->code }}</h1>
    </div>

    <div class="informacao-pagina">
        <p><a href="{{ route('warehouses.index') }}">&larr; Filiais</a></p>

        <livewire:warehouses.warehouse-editor :warehouse="$warehouse" />
    </div>
</div>
@endsection
