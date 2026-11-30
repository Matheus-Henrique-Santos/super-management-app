@extends('site.layouts.app')

@section('titulo', 'Sobre Nós')

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Olá, eu sou o Super Gestão</h1>
    </div>

    <div class="informacao-pagina">
        <p>O Super Gestão é um sistema online de compras e estoque para pequenas empresas: fornecedores, produtos, filiais e pedidos de compra em um só lugar.</p>
        <p>Cada empresa tem o seu espaço isolado, com a sua equipe e os seus dados.</p>
    </div>
</div>

@include('site.layouts._partials.footer')
@endsection
