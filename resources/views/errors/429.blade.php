@extends('site.layouts.app')

@section('titulo', 'Muitas tentativas')

@section('conteudo')
<div class="conteudo-pagina nao-encontrado">
    <div class="titulo-pagina">
        <h1>Muitas tentativas seguidas</h1>
    </div>

    <div class="informacao-pagina">
        <p>Por segurança, este pedido foi pausado. Aguarde um minuto e tente de novo.</p>
        {{-- A form posts to its own address: back is the form, not the home page. --}}
        <p><a href="{{ request()->isMethod('GET') && url()->previous() === url()->current() ? route('site.index') : url()->previous() }}">Voltar</a></p>
    </div>
</div>
@endsection
