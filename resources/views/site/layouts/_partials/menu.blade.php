@php
    $links = [
        ['site.index', 'Principal', 'site.index'],
        ['site.sobre-nos', 'Sobre Nós', 'site.sobre-nos'],
        ['site.contato', 'Contato', 'site.contato'],
    ];
    $panelLinks = [
        ['dashboard', 'Painel', 'dashboard', null],
        ['suppliers.index', 'Fornecedores', 'suppliers.*', null],
        ['products.index', 'Produtos', 'products.*', null],
        ['purchase-orders.index', 'Compras', 'purchase-orders.*', null],
        ['stock.index', 'Estoque', 'stock.*', null],
        ['replenishment.index', 'Reposição', 'replenishment.*', null],
        ['warehouses.index', 'Filiais', 'warehouses.*', null],
        ['team.index', 'Equipe', 'team.*', 'view-team'],
        ['audit.index', 'Auditoria', 'audit.*', 'view-audit-log'],
    ];
@endphp
<div class="topo">
    <div class="logo">
        <a href="{{ route('site.index') }}"><img src="{{ asset('img/logo.png') }}" alt="Super Gestão"></a>
    </div>

    <nav class="menu" aria-label="Menu principal">
        <ul>
            @foreach ($links as [$route, $label, $pattern])
                <li><a href="{{ route($route) }}" @if (request()->routeIs($pattern)) aria-current="page" @endif>{{ $label }}</a></li>
            @endforeach
            @auth
                @foreach ($panelLinks as [$route, $label, $pattern, $ability])
                    @if ($ability === null || auth()->user()->can($ability))
                        <li><a href="{{ route($route) }}" @if (request()->routeIs($pattern)) aria-current="page" @endif>{{ $label }}</a></li>
                    @endif
                @endforeach
                <li>
                    <form action="{{ route('logout') }}" method="post" class="form-sair">
                        @csrf
                        <button type="submit">Sair</button>
                    </form>
                </li>
            @else
                <li><a href="{{ route('login') }}" @if (request()->routeIs('login')) aria-current="page" @endif>Entrar</a></li>
                <li><a href="{{ route('register') }}" @if (request()->routeIs('register')) aria-current="page" @endif>Criar conta</a></li>
            @endauth
        </ul>
    </nav>
</div>
