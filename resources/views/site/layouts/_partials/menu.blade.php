<div class="topo">
    <div class="logo">
        <a href="{{ route('site.index') }}"><img src="{{ asset('img/logo.png') }}" alt="Super Gestão"></a>
    </div>

    <div class="menu">
        <ul>
            <li><a href="{{ route('site.index') }}">Principal</a></li>
            <li><a href="{{ route('site.sobre-nos') }}">Sobre Nós</a></li>
            <li><a href="{{ route('site.contato') }}">Contato</a></li>
            @auth
                <li><a href="{{ route('dashboard') }}">Painel</a></li>
                <li><a href="{{ route('suppliers.index') }}">Fornecedores</a></li>
                <li><a href="{{ route('products.index') }}">Produtos</a></li>
                <li><a href="{{ route('purchase-orders.index') }}">Compras</a></li>
                <li><a href="{{ route('stock.index') }}">Estoque</a></li>
                <li><a href="{{ route('replenishment.index') }}">Reposição</a></li>
                <li><a href="{{ route('warehouses.index') }}">Filiais</a></li>
                @can('view-team')
                    <li><a href="{{ route('team.index') }}">Equipe</a></li>
                @endcan
                @can('view-audit-log')
                    <li><a href="{{ route('audit.index') }}">Auditoria</a></li>
                @endcan
                <li>
                    <form action="{{ route('logout') }}" method="post" class="form-sair">
                        @csrf
                        <button type="submit">Sair</button>
                    </form>
                </li>
            @else
                <li><a href="{{ route('login') }}">Entrar</a></li>
                <li><a href="{{ route('register') }}">Criar conta</a></li>
            @endauth
        </ul>
    </div>
</div>
