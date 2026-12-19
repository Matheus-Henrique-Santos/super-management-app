<div>
    @if (session('status'))
        <div class="alerta-sucesso" role="status">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="alerta-erro" role="alert">{{ session('error') }}</div>
    @endif

    <p>
        Situação: <strong>{{ $order->status->label() }}</strong><br>
        Fornecedor: {{ $order->supplier->displayName() }} (CNPJ {{ $order->supplier->cnpj->formatted() }})<br>
        Entrega em: {{ $order->warehouse->label() }}<br>
        Previsão: {{ \App\Support\LocalTime::calendarDate($order->expected_on) }}<br>
        Criado por: {{ $order->creator?->name ?? '—' }} em {{ \App\Support\LocalTime::dateTime($order->created_at) }}
        @if ($order->submitted_at)
            <br>Enviado em: {{ \App\Support\LocalTime::dateTime($order->submitted_at) }}
        @endif
        @if ($order->received_at)
            <br>Recebido em: {{ \App\Support\LocalTime::dateTime($order->received_at) }}
        @endif
        @if ($order->cancelled_at)
            <br>Cancelado em: {{ \App\Support\LocalTime::dateTime($order->cancelled_at) }}
        @endif
    </p>

    @if ($order->notes)
        <p>Observações: {{ $order->notes }}</p>
    @endif

    @if ($canSubmit || $canCancel)
        <div class="barra-filtros">
            @if ($canSubmit)
                <button type="button" wire:click="submit" class="borda-preta" wire:loading.attr="disabled">Enviar ao fornecedor</button>
            @endif
            @if ($canCancel)
                <button type="button" wire:click="cancel" wire:confirm="Cancelar o pedido {{ $order->code() }}? O que já foi recebido continua no estoque." class="borda-preta botao-perigo">Cancelar pedido</button>
            @endif
        </div>
    @endif

    <h2>Itens</h2>

    <form wire:submit="receive" novalidate>
        <x-table-scroll label="Itens do pedido">
            <table class="tabela-equipe">
                <thead>
                    <tr>
                        <th>SKU</th><th>Produto</th><th>Pedido</th><th>Recebido</th><th>Pendente</th><th>Custo unit.</th><th>Total</th>
                        @if ($canReceive)<th>Recebendo agora</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->items as $item)
                        <tr wire:key="item-{{ $item->id }}">
                            <td>{{ $item->product->sku }}</td>
                            <td>{{ $item->product->name }}</td>
                            <td>{{ $item->quantity }} {{ $item->product->unit->value }}</td>
                            <td>{{ $item->received_quantity }}</td>
                            <td>{{ $item->pendingQuantity() }}</td>
                            <td>{{ $item->unitCost()->format() }}</td>
                            <td>{{ $item->total()->format() }}</td>
                            @if ($canReceive)
                                <td>
                                    @if ($item->pendingQuantity() > 0)
                                        <input @invalid("quantities.{$item->id}") type="text" inputmode="numeric" wire:model="quantities.{{ $item->id }}" class="borda-preta" aria-label="Quantidade recebida de {{ $item->product->name }}" placeholder="0">
                                        @error("quantities.{$item->id}") <span class="erro-campo" id="{{ \App\Support\FieldError::id("quantities.{$item->id}") }}">{{ $message }}</span> @enderror
                                    @else
                                        Completo
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr><th colspan="6">Total do pedido</th><th>{{ $order->total()->format() }}</th>@if ($canReceive)<th></th>@endif</tr>
                </tfoot>
            </table>
        </x-table-scroll>

        @if ($canReceive)
            @error('quantities') <span class="erro-campo" id="{{ \App\Support\FieldError::id('quantities') }}">{{ $message }}</span> @enderror
            <button type="submit" class="borda-preta" wire:loading.attr="disabled">REGISTRAR RECEBIMENTO</button>
        @endif
    </form>

    <h2>Recebimentos</h2>

    @if ($order->receipts->isEmpty())
        <p>Nenhuma entrega registrada.</p>
    @else
        <x-table-scroll label="Recebimentos">
            <table class="tabela-equipe">
                <thead>
                    <tr><th>Data</th><th>Itens</th><th>Unidades</th><th>Por</th></tr>
                </thead>
                <tbody>
                    @foreach ($order->receipts as $receipt)
                        <tr wire:key="receipt-{{ $receipt->id }}">
                            <td>{{ \App\Support\LocalTime::dateTime($receipt->created_at) }}</td>
                            <td>{{ $receipt->items->count() }}</td>
                            <td>{{ $receipt->items->sum('quantity') }}</td>
                            <td>{{ $receipt->user?->name ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-table-scroll>
    @endif
</div>
