@extends('site.layouts.app')

@section('titulo', 'Filiais')

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Filiais</h1>
    </div>

    <div class="informacao-pagina">
        @if (session('status'))
            <div class="alerta-sucesso" role="status">{{ session('status') }}</div>
        @endif

        @if ($canManage)
            <p><a href="{{ route('warehouses.create') }}" class="botao">Nova filial</a></p>
        @endif

        @if ($warehouses->isEmpty())
            <p>Nenhuma filial cadastrada ainda.</p>
        @else
            <x-table-scroll label="Filiais">
                <table class="tabela-equipe">
                    <thead>
                        <tr><th>Código</th><th>Nome</th><th>Cidade/UF</th><th>Produtos em estoque</th><th>Unidades</th><th>Ações</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($warehouses as $warehouse)
                            <tr>
                                <td>{{ $warehouse->code }}</td>
                                <td>{{ $warehouse->name }}</td>
                                <td>{{ collect([$warehouse->city, $warehouse->state?->value])->filter()->implode('/') ?: '—' }}</td>
                                <td>{{ $warehouse->stocked_products_count }}</td>
                                <td>{{ (int) $warehouse->units_in_stock }}</td>
                                <td>
                                    <a href="{{ route('stock.index', ['filial' => $warehouse->id]) }}">Ver estoque</a>
                                    @if ($canManage)
                                        <a href="{{ route('warehouses.edit', $warehouse) }}">Editar</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-table-scroll>
        @endif
    </div>
</div>
@endsection
