@extends('site.layouts.app')

@section('titulo', 'Página não encontrada')

@section('conteudo')
<div class="conteudo-pagina nao-encontrado">
    <div class="titulo-pagina">
        <h1>Página não encontrada</h1>
    </div>

    <div class="informacao-pagina">
        <p>A página que você procura não existe ou foi removida.</p>
        <p><a href="{{ route('site.index') }}">Voltar para a página inicial</a></p>
    </div>
</div>
@endsection
