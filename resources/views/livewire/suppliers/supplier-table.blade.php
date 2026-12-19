<div>
    <div class="barra-filtros">
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Buscar por nome ou CNPJ" aria-label="Buscar fornecedor" class="borda-preta">

        <label class="opcao-marcavel">
            <input type="checkbox" wire:model.live="trashed"> Lixeira
        </label>

        @if ($canManage)
            <a href="{{ route('suppliers.create') }}" class="botao">Novo fornecedor</a>
        @endif

        <span class="carregando" wire:loading role="status">Atualizando…</span>
    </div>

    @if ($suppliers->isEmpty())
        <p>{{ $trashed ? 'A lixeira está vazia.' : ($search !== '' ? 'Nenhum fornecedor encontrado.' : 'Nenhum fornecedor cadastrado ainda.') }}</p>
    @else
        <x-table-scroll label="Fornecedores">
            <table wire:loading.class="lista-carregando" class="tabela-equipe">
                <thead>
                    <tr><th>Fornecedor</th><th>CNPJ</th><th>Contato</th><th>Cidade/UF</th>@if ($canManage)<th>Ações</th>@endif</tr>
                </thead>
                <tbody>
                    @foreach ($suppliers as $supplier)
                        <tr wire:key="supplier-{{ $supplier->id }}">
                            <td>
                                {{ $supplier->displayName() }}
                                @if ($supplier->trade_name)
                                    <br><small>{{ $supplier->name }}</small>
                                @endif
                            </td>
                            <td>{{ $supplier->cnpj->formatted() }}</td>
                            <td>{{ $supplier->email ?? '—' }}@if ($supplier->phone)<br><small>{{ $supplier->phone }}</small>@endif</td>
                            <td>{{ collect([$supplier->city, $supplier->state?->value])->filter()->implode('/') ?: '—' }}</td>
                            @if ($canManage)
                                <td>
                                    @if ($trashed)
                                        <button type="button" wire:click="restore({{ $supplier->id }})">Restaurar</button>
                                    @else
                                        <a href="{{ route('suppliers.edit', $supplier) }}">Editar</a>
                                        <button type="button" class="botao-perigo" wire:click="delete({{ $supplier->id }})" wire:confirm="Excluir {{ $supplier->displayName() }}?">Excluir</button>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-table-scroll>

        {{ $suppliers->links('pagination.lista') }}
    @endif
</div>
