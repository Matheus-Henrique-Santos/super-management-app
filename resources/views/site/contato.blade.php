@extends('site.layouts.app')

@section('titulo', 'Contato')

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Entre em contato conosco</h1>
    </div>

    <div class="informacao-pagina">
        <div class="contato-principal">
            <x-site.contact-form :reasons="$reasons">
                <p>A nossa equipe retornará o mais breve possível.</p>
                <p>O tempo médio de resposta é de 48 horas.</p>
            </x-site.contact-form>
        </div>
    </div>
</div>

@include('site.layouts._partials.footer')
@endsection
