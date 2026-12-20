<div>
    @if (session('error'))
        <div class="alerta-erro" role="alert">{{ session('error') }}</div>
    @endif

    <p>Produtos abaixo do estoque mínimo em cada filial, já descontado o que está a caminho em pedidos abertos (rascunhos inclusive). A sugestão repõe até o estoque máximo, com o fornecedor de menor custo.</p>

    <div class="barra-filtros">
        <label for="reorder-warehouse">Filial</label>
        <select id="reorder-warehouse" wire:model.live="warehouseId" class="borda-preta">
            <option value="0">Todas</option>
            @foreach ($warehouses as $warehouse)
                <option value="{{ $warehouse->id }}">{{ $warehouse->code }} — {{ $warehouse->name }}</option>
            @endforeach
        </select>

        <span class="carregando" wire:loading role="status">Atualizando…</span>
    </div>

    <x-draft-orders-notice :count="$pendingDrafts" />

    @forelse ($groups as $group)
        <section class="grupo-reposicao" wire:key="group-{{ $group['warehouse']->id }}-{{ $group['supplier']?->id ?? 0 }}">
            <h2>{{ $group['warehouse']->code }} · {{ $group['supplier']?->displayName() ?? 'Sem fornecedor cadastrado' }}</h2>

            <x-table-scroll :label="'Reposição de '.$group['warehouse']->code.' por '.($group['supplier']?->displayName() ?? 'fornecedor não cadastrado')">
                <table wire:loading.class="lista-carregando" class="tabela-equipe">
                    <thead>
                        <tr><th>Produto</th><th>Saldo</th><th>A caminho</th><th>Mínimo</th><th>Máximo</th><th>Sugerido</th><th>Custo unit.</th><th>Subtotal</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($group['items'] as $suggestion)
                            <tr wire:key="suggestion-{{ $suggestion->warehouse->id }}-{{ $suggestion->product->id }}">
                                <td>{{ $suggestion->product->sku }} — {{ $suggestion->product->name }}</td>
                                <td>{{ $suggestion->balance }}</td>
                                <td>{{ $suggestion->incoming }}</td>
                                <td>{{ $suggestion->product->min_stock }}</td>
                                <td>{{ $suggestion->product->max_stock ?? '—' }}</td>
                                <td><strong>{{ $suggestion->quantity }} {{ $suggestion->product->unit->value }}</strong></td>
                                <td>{{ $suggestion->unitCost?->format() ?? '—' }}</td>
                                <td>{{ $suggestion->total()?->format() ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-table-scroll>

            @if ($group['supplier'] === null)
                <p>Cadastre um fornecedor com custo para estes produtos para poder gerar o pedido.</p>
            @else
                <p>
                    Total estimado: {{ $group['total']->format() }}
                    @if ($canDraft)
                        <button type="button" class="borda-preta"
                            wire:click="draft({{ $group['warehouse']->id }}, {{ $group['supplier']->id }})"
                            wire:loading.attr="disabled">Gerar pedido rascunho</button>
                    @endif
                </p>
            @endif
        </section>
    @empty
        <p>Nada abaixo do mínimo, contando o que já está a caminho em pedidos abertos.</p>
    @endforelse
</div>
