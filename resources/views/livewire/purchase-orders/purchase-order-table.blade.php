<div>
    @if (session('status'))
        <div class="alerta-sucesso" role="status">{{ session('status') }}</div>
    @endif

    <div class="barra-filtros">
        <label for="orders-status">Situação</label>
        <select id="orders-status" wire:model.live="status" class="borda-preta">
            <option value="abertos">Aguardando entrega</option>
            <option value="todos">Todos</option>
            @foreach ($statuses as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </select>

        @if ($canCreate)
            <a href="{{ route('purchase-orders.create') }}" class="borda-preta">Novo pedido</a>
        @endif

        <span class="carregando" wire:loading role="status">Atualizando…</span>
    </div>

    <x-draft-orders-notice :count="$pendingDrafts" />

    @if ($orders->isEmpty())
        <p>Nenhum pedido nesta situação.</p>
    @else
        <x-table-scroll label="Pedidos de compra">
            <table wire:loading.class="lista-carregando" class="tabela-equipe">
                <thead>
                    <tr><th>Pedido</th><th>Fornecedor</th><th>Entrega em</th><th>Previsão</th><th>Total</th><th>Situação</th></tr>
                </thead>
                <tbody>
                    @foreach ($orders as $order)
                        <tr wire:key="order-{{ $order->id }}">
                            <td><a href="{{ route('purchase-orders.show', $order) }}">{{ $order->code() }}</a></td>
                            <td>{{ $order->supplier->displayName() }}</td>
                            <td>{{ $order->warehouse->code }}</td>
                            <td>{{ \App\Support\LocalTime::calendarDate($order->expected_on) }}</td>
                            <td>{{ \App\Support\Money::fromCents((int) $order->total_cents)->format() }}</td>
                            <td>{{ $order->status->label() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-table-scroll>

        {{ $orders->links('pagination.lista') }}
    @endif
</div>
