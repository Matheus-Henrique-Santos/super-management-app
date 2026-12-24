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
        @include('site.layouts._partials.menu')
        @yield('conteudo')
        {{-- Shown by js/session-expired.js when a Livewire action gets a 419 (session or page out of date).
             Last in the page, so it never comes before the page's own content; fixed on top when shown. --}}
        <div id="session-expired" class="sessao-expirada" role="alert" hidden>
            <p><strong>Esta página expirou.</strong> Ela ficou aberta por muito tempo ou o sistema foi atualizado, e a última ação não foi feita. Recarregue para continuar.</p>
            <button type="button" class="botao">Recarregar</button>
        </div>
    </body>
</html>
