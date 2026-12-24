<!DOCTYPE html>
<html lang="pt-BR">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>@yield('titulo', 'Compras e estoque') | Super Gestão</title>
        <link rel="stylesheet" href="{{ asset('css/style_basic.css') }}">
        <script src="{{ asset('js/confirmar.js') }}" defer></script>
        <script src="{{ asset('js/form-focus.js') }}" defer></script>
        <script src="{{ asset('js/session-expired.js') }}" defer></script>
    </head>

    <body>
        {{-- Shown by js/session-expired.js when a Livewire action finds the session gone (419). --}}
        <div id="session-expired" class="sessao-expirada" role="alert" hidden>
            <p><strong>Sua sessão expirou.</strong> A página ficou aberta por muito tempo e, por segurança, a última ação não foi feita. Recarregue para continuar.</p>
            <button type="button" class="botao">Recarregar</button>
        </div>
        @include('site.layouts._partials.menu')
        @yield('conteudo')
    </body>
</html>
