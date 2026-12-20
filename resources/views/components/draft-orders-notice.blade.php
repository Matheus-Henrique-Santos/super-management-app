@props(['count'])

{{-- A draft already counts as "on its way" for the replenishment, so someone must remember to send it. --}}
@if ($count > 0)
    <p class="aviso-painel">
        {{ trans_choice('{1} :count pedido em rascunho ainda não foi enviado ao fornecedor.|[2,*] :count pedidos em rascunho ainda não foram enviados ao fornecedor.', $count, ['count' => $count]) }}
        <a href="{{ route('purchase-orders.index', ['situacao' => \App\Enums\PurchaseOrderStatus::Draft->value]) }}">Ver rascunhos</a>
    </p>
@endif
