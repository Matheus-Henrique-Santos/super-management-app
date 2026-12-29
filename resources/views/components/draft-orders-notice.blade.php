@props(['count'])

{{-- A draft already counts as "on its way" for the replenishment, so someone must remember to send it. --}}
@if ($count > 0)
    <div class="aviso-rascunhos" data-draft-notice>
        <svg class="aviso-rascunhos-icone" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9 2.4 17.6A2 2 0 0 0 4.1 20.6h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z" />
        </svg>
        <p>
            <strong>{{ trans_choice('{1} :count pedido em rascunho ainda não foi enviado ao fornecedor.|[2,*] :count pedidos em rascunho ainda não foram enviados ao fornecedor.', $count, ['count' => $count]) }}</strong>
            A reposição já conta {{ $count === 1 ? 'os itens dele' : 'os itens deles' }} como a caminho.
        </p>
        <a class="aviso-rascunhos-acao" href="{{ route('purchase-orders.index', ['situacao' => \App\Enums\PurchaseOrderStatus::Draft->value]) }}">Ver rascunhos</a>
    </div>
@endif
