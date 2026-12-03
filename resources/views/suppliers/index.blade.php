@extends('site.layouts.app')

@section('titulo', 'Fornecedores')

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Fornecedores</h1>
    </div>

    <div class="informacao-pagina">
        @if (session('status'))
            <div class="alerta-sucesso" role="status">{{ session('status') }}</div>
        @endif

        <livewire:suppliers.supplier-table />
    </div>
</div>
@endsection
