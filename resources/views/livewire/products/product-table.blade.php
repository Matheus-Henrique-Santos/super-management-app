<div>
    <div class="barra-filtros">
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Buscar por nome ou SKU" aria-label="Buscar produto" class="borda-preta">

        <label class="opcao-marcavel">
            <input type="checkbox" wire:model.live="trashed"> Lixeira
        </label>

        @if ($canManage)
            <a href="{{ route('products.create') }}" class="botao">Novo produto</a>
            <a href="{{ route('products.import') }}" class="botao">Importar CSV</a>
        @endif

        <span class="carregando" wire:loading role="status">Atualizando…</span>
    </div>

    @error('delete')
        <div class="alerta-erro" role="alert">{{ $message }}</div>
    @enderror

    @if ($products->isEmpty())
        <p>{{ $trashed ? 'A lixeira está vazia.' : ($search !== '' ? 'Nenhum produto encontrado.' : 'Nenhum produto cadastrado ainda.') }}</p>
    @else
        <x-table-scroll label="Produtos">
            <table wire:loading.class="lista-carregando" class="tabela-equipe">
                <thead>
                    <tr><th>SKU</th><th>Produto</th><th>Preço</th><th>Estoque mín./máx.</th><th>Fornecedores</th>@if ($canManage)<th>Ações</th>@endif</tr>
                </thead>
                <tbody>
                    @foreach ($products as $product)
                        <tr wire:key="product-{{ $product->id }}">
                            <td>{{ $product->sku }}</td>
                            <td>{{ $product->name }}<br><small>{{ $product->unit->label() }}</small></td>
                            <td>{{ $product->price()->format() }}</td>
                            <td>{{ $product->min_stock }} / {{ $product->max_stock ?? '—' }} {{ $product->unit->value }}</td>
                            <td>{{ $product->suppliers_count }}</td>
                            @if ($canManage)
                                <td>
                                    @if ($trashed)
                                        <button type="button" wire:click="restore({{ $product->id }})">Restaurar</button>
                                    @else
                                        <a href="{{ route('products.edit', $product) }}">Editar</a>
                                        <button type="button" class="botao-perigo" wire:click="delete({{ $product->id }})" wire:confirm="Excluir {{ $product->name }}?">Excluir</button>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-table-scroll>

        {{ $products->links('pagination.lista') }}
    @endif
</div>
