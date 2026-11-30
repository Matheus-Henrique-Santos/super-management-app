@extends('site.layouts.app')

@section('conteudo')
<div class="conteudo-destaque">
    <div class="esquerda">
        <div class="informacoes">
            <h1>Sistema Super Gestão</h1>
            <p>Compras e estoque da sua empresa em um só lugar, com cada filial sob controle.</p>
            <div class="chamada">
                <img src="{{ asset('img/check.png') }}" alt="">
                <span class="texto-branco">Gestão completa e descomplicada</span>
            </div>

            <div class="chamada">
                <img src="{{ asset('img/check.png') }}" alt="">
                <span class="texto-branco">Sua empresa na nuvem</span>
            </div>
        </div>

        <div class="video">
            <img src="{{ asset('img/player_video.jpg') }}" alt="Vídeo de apresentação">
        </div>
    </div>

    <div class="direita">
        <div class="contato">
            <h1>Contato</h1>
            <p>Caso tenha qualquer dúvida, entre em contato com a nossa equipe pelo formulário abaixo.</p>
            <x-site.contact-form :reasons="$reasons" variant="borda-branca" />
        </div>
    </div>
</div>
@endsection
