@extends('site.layouts.app')

@section('titulo', 'Painel')

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>{{ $tenant->name }}</h1>
    </div>

    <div class="informacao-pagina">
        @if (session('status'))
            <div class="alerta-sucesso" role="status">{{ session('status') }}</div>
        @endif

        <p>Olá, {{ auth()->user()?->name }} ({{ auth()->user()?->role->label() }}).</p>
        <p>Equipe: {{ trans_choice('{1} :count pessoa|[2,*] :count pessoas', $teamSize, ['count' => $teamSize]) }}</p>
        @if ($tenant->cnpj)
            <p>CNPJ: {{ $tenant->cnpj }}</p>
        @endif
        <p>Fornecedores: {{ $supplierCount }} — <a href="{{ route('suppliers.index') }}">ver cadastro</a>.</p>
        <p>Produtos: {{ $productCount }} — <a href="{{ route('products.index') }}">ver catálogo</a>.</p>
        <p>Filiais: {{ $warehouseCount }} — <a href="{{ route('stock.index') }}">ver estoque</a>.</p>
        <p>Pedidos de compra chegam na próxima versão — veja o roadmap do projeto.</p>
    </div>
</div>
@endsection
