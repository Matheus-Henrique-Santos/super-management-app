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

        <p>Olá, {{ auth()->user()?->name }} ({{ auth()->user()?->role->label() }}). <a href="{{ route('account.password.edit') }}">Trocar senha</a></p>

        <div class="cartoes-painel">
            <section class="cartao-painel" aria-labelledby="valor-estoque">
                <h2 id="valor-estoque">Valor do estoque</h2>
                <p class="numero-painel">{{ $metrics->stockValue->format() }}</p>
                <p>{{ trans_choice('{0} nenhuma unidade|{1} :count unidade|[2,*] :count unidades', $metrics->stockUnits, ['count' => number_format($metrics->stockUnits, 0, ',', '.')]) }} em estoque, ao menor custo de fornecedor.</p>
                @if ($metrics->unpricedProducts > 0)
                    <p class="aviso-painel">{{ trans_choice('{1} :count produto em estoque sem custo de fornecedor ficou fora do valor.|[2,*] :count produtos em estoque sem custo de fornecedor ficaram fora do valor.', $metrics->unpricedProducts, ['count' => $metrics->unpricedProducts]) }}</p>
                @endif
                <a href="{{ route('stock.index') }}">Ver estoque</a>
            </section>

            <section class="cartao-painel {{ $metrics->belowMinimum > 0 ? 'cartao-alerta' : '' }}" aria-labelledby="itens-criticos">
                <h2 id="itens-criticos">Itens abaixo do mínimo</h2>
                <p class="numero-painel">{{ $metrics->belowMinimum }}</p>
                <p>{{ trans_choice('{0} Nenhum zerado.|{1} :count zerado.|[2,*] :count zerados.', $metrics->outOfStock, ['count' => $metrics->outOfStock]) }} Contagem por produto e filial.</p>
                <a href="{{ route('replenishment.index') }}">Ver reposição</a>
            </section>

            <section class="cartao-painel {{ $metrics->overdueOrders > 0 ? 'cartao-alerta' : '' }}" aria-labelledby="pedidos-abertos">
                <h2 id="pedidos-abertos">Pedidos aguardando entrega</h2>
                <p class="numero-painel">{{ $metrics->openOrders }}</p>
                <p>{{ $metrics->openOrdersValue->format() }} a receber.
                    @if ($metrics->overdueOrders > 0)
                        {{ trans_choice('{1} :count atrasado.|[2,*] :count atrasados.', $metrics->overdueOrders, ['count' => $metrics->overdueOrders]) }}
                    @endif
                </p>
                <x-draft-orders-notice :count="$metrics->draftOrders" />
                <a href="{{ route('purchase-orders.index') }}">Ver compras</a>
            </section>
        </div>

        <p class="resumo-cadastros">
            Equipe: {{ trans_choice('{1} :count pessoa|[2,*] :count pessoas', $teamSize, ['count' => $teamSize]) }}
            · <a href="{{ route('suppliers.index') }}">Fornecedores: {{ $supplierCount }}</a>
            · <a href="{{ route('products.index') }}">Produtos: {{ $productCount }}</a>
            · <a href="{{ route('warehouses.index') }}">Filiais: {{ $warehouseCount }}</a>
            @if ($tenant->cnpj)
                · CNPJ: {{ $tenant->cnpj }}
            @endif
        </p>

        @if ($canViewAudit)
            <section aria-labelledby="ultimas-atividades">
                <h2 id="ultimas-atividades">Últimas atividades</h2>
                @if ($recentActivity->isEmpty())
                    <p>Nenhuma atividade registrada ainda.</p>
                @else
                    <ul class="lista-atividades">
                        @foreach ($recentActivity as $activity)
                            <li>
                                <small>{{ \App\Support\LocalTime::shortDateTime($activity->created_at) }}</small>
                                {{ $activity->actorName() }} {{ mb_strtolower($activity->action->label()) }} {{ mb_strtolower($activity->subject_type->label()) }}
                                <strong>{{ $activity->subject_label }}</strong>
                            </li>
                        @endforeach
                    </ul>
                    <a href="{{ route('audit.index') }}">Ver auditoria completa</a>
                @endif
            </section>
        @endif
    </div>
</div>
@endsection
