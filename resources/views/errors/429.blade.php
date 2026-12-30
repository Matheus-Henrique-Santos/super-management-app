@extends('site.layouts.app')

@section('titulo', 'Muitas tentativas')

@php
    // Retry-After comes from the limit that was hit: a minute for most forms, up to ten minutes
    // for the links sent to one e-mail. Only the wait is shown, never which limit fired.
    $retryAfter = isset($exception) ? (int) ($exception->getHeaders()['Retry-After'] ?? 0) : 0;
    $minutes = (int) ceil($retryAfter / 60);
    $wait = match (true) {
        $retryAfter > 60 => "Espere {$minutes} minutos",
        $retryAfter >= 50 => 'Espere um minuto',
        $retryAfter > 1 => "Espere {$retryAfter} segundos",
        default => 'Espere um instante',
    };
@endphp

@section('conteudo')
<div class="conteudo-pagina nao-encontrado">
    <div class="titulo-pagina">
        <h1>Muitas tentativas seguidas</h1>
    </div>

    <div class="informacao-pagina">
        <p>Por segurança, este pedido foi pausado. {{ $wait }} e tente de novo.</p>
        {{-- A form posts to its own address: back is the form, not the home page. --}}
        <p><a href="{{ request()->isMethod('GET') && url()->previous() === url()->current() ? route('site.index') : url()->previous() }}">Voltar</a></p>
    </div>
</div>
@endsection
