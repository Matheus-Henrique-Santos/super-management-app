<!DOCTYPE html>
<html lang="pt-BR">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>@yield('titulo', 'Compras e estoque') | Super Gestão</title>
        <link rel="stylesheet" href="{{ asset('css/style_basic.css') }}">
        <script src="{{ asset('js/confirmar.js') }}" defer></script>
        <script src="{{ asset('js/form-focus.js') }}" defer></script>
    </head>

    <body>
        @include('site.layouts._partials.menu')
        @yield('conteudo')
    </body>
</html>
