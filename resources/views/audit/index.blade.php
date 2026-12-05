@extends('site.layouts.app')

@section('titulo', 'Auditoria')

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Auditoria</h1>
    </div>

    <div class="informacao-pagina">
        <p>Quem alterou o quê, e quando: fornecedores, produtos, pedidos de compra, filiais e equipe. Os registros não podem ser editados nem apagados.</p>

        <livewire:audit.activity-log />
    </div>
</div>
@endsection
