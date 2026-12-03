@extends('site.layouts.app')

@section('titulo', 'Editar '.$supplier->displayName())

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Editar fornecedor</h1>
    </div>

    <div class="informacao-pagina">
        <p><a href="{{ route('suppliers.index') }}">&larr; Fornecedores</a></p>

        <livewire:suppliers.supplier-editor :supplier="$supplier" />
    </div>
</div>
@endsection
