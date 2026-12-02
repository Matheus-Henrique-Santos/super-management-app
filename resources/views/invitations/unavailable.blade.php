@extends('site.layouts.app')

@section('titulo', 'Convite indisponível')

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Convite indisponível</h1>
    </div>

    <div class="informacao-pagina">
        <p>{{ $reason ?? 'Este convite expirou ou já foi usado. Peça um novo convite ao proprietário da empresa.' }}</p>
        <p><a href="{{ route('login') }}">Ir para o login</a></p>
    </div>
</div>
@endsection
