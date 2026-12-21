@extends('site.layouts.app')

@section('titulo', 'Página expirada')

@section('conteudo')
<div class="conteudo-pagina nao-encontrado">
    <div class="titulo-pagina">
        <h1>A página ficou aberta tempo demais</h1>
    </div>

    <div class="informacao-pagina">
        <p>Por segurança, o formulário venceu e nada foi enviado. Volte, recarregue a página e envie de novo.</p>
        {{-- A form posts to its own address: back is the form, not the home page. --}}
        <p><a href="{{ request()->isMethod('GET') && url()->previous() === url()->current() ? route('site.index') : url()->previous() }}">Voltar</a></p>
    </div>
</div>
@endsection
