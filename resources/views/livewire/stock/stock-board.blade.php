<div>
    @if ($warehouse === null)
        <p>Nenhuma filial cadastrada ainda.
            @can('create', \App\Models\Warehouse::class)
                <a href="{{ route('warehouses.create') }}">Cadastre a primeira filial</a> para começar a controlar o estoque.
            @else
                Peça a um gestor para cadastrar a primeira filial.
            @endcan
        </p>
    @else
        <div class="barra-filtros">
            <label for="stock-warehouse">Filial</label>
            <select id="stock-warehouse" wire:model.live="warehouseId" class="borda-preta">
                @foreach ($warehouses as $option)
                    <option value="{{ $option->id }}">{{ $option->label() }}</option>
                @endforeach
            </select>

            <span class="carregando" wire:loading role="status">Atualizando…</span>
        </div>

        @if (session('stock-status'))
            <div class="alerta-sucesso" role="status">{{ session('stock-status') }}</div>
        @endif

        <h2>Registrar movimentação em {{ $warehouse->code }}</h2>

        <div class="form-autenticacao">
            <form wire:submit="record" novalidate>
                <label for="movement-operation">Operação</label>
                <select @invalid('form.operation') id="movement-operation" wire:model.live="form.operation" class="borda-preta">
                    @foreach ($operations as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
                @error('form.operation') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.operation') }}">{{ $message }}</span> @enderror

                <label for="movement-product">Produto</label>
                <select @invalid('form.productId') id="movement-product" wire:model="form.productId" class="borda-preta">
                    <option value="">—</option>
                    @foreach ($formProducts as $option)
                        <option value="{{ $option->id }}">{{ $option->sku }} — {{ $option->name }} ({{ $option->unit->value }})</option>
                    @endforeach
                </select>
                @error('form.productId') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.productId') }}">{{ $message }}</span> @enderror

                <label for="movement-quantity">{{ $form->operation === 'adjustment' ? 'Quantidade contada' : 'Quantidade' }}</label>
                <input @invalid('form.quantity') id="movement-quantity" type="number" min="0" step="1" wire:model="form.quantity" class="borda-preta">
                @error('form.quantity') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.quantity') }}">{{ $message }}</span> @enderror

                @if ($form->operation === 'transfer')
                    <label for="movement-target">Filial de destino</label>
                    <select @invalid('form.targetWarehouseId') id="movement-target" wire:model="form.targetWarehouseId" class="borda-preta">
                        <option value="">—</option>
                        @foreach ($warehouses as $option)
                            @if ($option->id !== $warehouse->id)
                                <option value="{{ $option->id }}">{{ $option->label() }}</option>
                            @endif
                        @endforeach
                    </select>
                    @error('form.targetWarehouseId') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.targetWarehouseId') }}">{{ $message }}</span> @enderror
                @endif

                <label for="movement-reason">Motivo{{ $form->operation === 'adjustment' ? '' : ' (opcional)' }}</label>
                <input @invalid('form.reason') id="movement-reason" type="text" wire:model="form.reason" class="borda-preta" maxlength="255" placeholder="Ex.: NF 1234, consumo interno, inventário">
                @error('form.reason') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.reason') }}">{{ $message }}</span> @enderror

                <button type="submit" class="borda-preta" wire:loading.attr="disabled">REGISTRAR</button>
            </form>
        </div>

        <h2>Saldo em {{ $warehouse->code }}</h2>

        <div class="barra-filtros" role="search" aria-label="Filtrar o estoque">
            <label for="stock-search">Buscar produto</label>
            <input id="stock-search" type="search" wire:model.live.debounce.300ms="search" placeholder="Nome ou SKU" class="borda-preta">
            @if ($search !== '' || $movementProduct !== '')
                <button type="button" wire:click="clearFilters" class="borda-preta">Limpar filtros</button>
            @endif
        </div>

        @if ($products === null || $products->isEmpty())
            @if ($search !== '')
                <p role="status">Nenhum produto encontrado para “{{ $search }}”. Confira o nome ou o SKU, ou limpe os filtros para ver todos.</p>
            @else
                <p>Nenhum produto cadastrado ainda.</p>
            @endif
        @else
            <x-table-scroll label="Saldo por produto">
                <table wire:loading.class="lista-carregando" class="tabela-equipe tabela-cartoes">
                    <thead>
                        <tr><th>SKU</th><th>Produto</th><th>Saldo</th><th>Mín./máx.</th><th>Situação</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($products as $product)
                            @php($balance = (int) $product->balance)
                            <tr wire:key="stock-{{ $product->id }}">
                                <td data-label="SKU">{{ $product->sku }}</td>
                                <td data-label="Produto">{{ $product->name }}</td>
                                <td data-label="Saldo">{{ $balance }} {{ $product->unit->value }}</td>
                                <td data-label="Mín./máx.">{{ $product->min_stock }} / {{ $product->max_stock ?? '—' }}</td>
                                <td data-label="Situação">
                                    @if ($balance < $product->min_stock)
                                        <strong>Abaixo do mínimo</strong>
                                    @elseif ($product->max_stock !== null && $balance > $product->max_stock)
                                        Acima do máximo
                                    @else
                                        OK
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-table-scroll>

            {{ $products->links('pagination.lista') }}
        @endif

        <h2>Movimentações em {{ $warehouse->code }}</h2>

        <div class="barra-filtros">
            <label for="movement-filter">Movimentações de</label>
            <select id="movement-filter" wire:model.live="movementProduct" class="borda-preta">
                <option value="">Todos os produtos</option>
                @foreach ($movementProducts as $option)
                    <option value="{{ $option->id }}">{{ $option->sku }} — {{ $option->name }}{{ $option->trashed() ? ' (excluído)' : '' }}</option>
                @endforeach
            </select>
        </div>

        @if ($movements === null || $movements->isEmpty())
            <p>{{ $movementProduct !== '' ? 'Nenhuma movimentação deste produto nesta filial.' : 'Nenhuma movimentação registrada nesta filial.' }}</p>
        @else
            <x-table-scroll label="Movimentações">
                <table wire:loading.class="lista-carregando" class="tabela-equipe tabela-cartoes">
                    <thead>
                        <tr><th>Data</th><th>Operação</th><th>Produto</th><th>Quantidade</th><th>Saldo após</th><th>Motivo</th><th>Por</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($movements as $movement)
                            <tr wire:key="movement-{{ $movement->id }}">
                                <td data-label="Data">{{ \App\Support\LocalTime::dateTime($movement->created_at) }}</td>
                                <td data-label="Operação">{{ $movement->type->label() }}</td>
                                <td data-label="Produto">{{ $movement->product->name }}</td>
                                <td data-label="Quantidade">{{ $movement->quantity > 0 ? '+' : '' }}{{ $movement->quantity }}</td>
                                <td data-label="Saldo após">{{ $movement->balance_after }}</td>
                                <td data-label="Motivo">{{ $movement->reason ?? '—' }}</td>
                                <td data-label="Por">{{ $movement->user?->name ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-table-scroll>

            {{ $movements->links('pagination.lista', ['label' => 'Páginas das movimentações']) }}
        @endif
    @endif
</div>
