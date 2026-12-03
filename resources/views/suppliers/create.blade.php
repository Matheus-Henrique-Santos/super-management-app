@extends('site.layouts.app')

@section('titulo', 'Novo fornecedor')

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Novo fornecedor</h1>
    </div>

    <div class="informacao-pagina">
        <p><a href="{{ route('suppliers.index') }}">&larr; Fornecedores</a></p>

        <livewire:suppliers.supplier-editor />
    </div>
</div>
@endsection
