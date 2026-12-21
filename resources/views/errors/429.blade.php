@extends('site.layouts.app')

@section('titulo', 'Muitas tentativas')

@section('conteudo')
<div class="conteudo-pagina nao-encontrado">
    <div class="titulo-pagina">
        <h1>Muitas tentativas seguidas</h1>
    </div>

    <div class="informacao-pagina">
        <p>Por segurança, este pedido foi pausado. Aguarde um minuto e tente de novo.</p>
        <p><a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('site.index') }}">Voltar</a></p>
    </div>
</div>
@endsection
