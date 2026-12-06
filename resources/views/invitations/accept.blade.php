@extends('site.layouts.app')

@section('titulo', 'Aceitar convite')

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Entrar para a equipe {{ $invitation->tenant->name }}</h1>
    </div>

    <div class="informacao-pagina">
        <p>Você foi convidado(a) como <strong>{{ $invitation->role->label() }}</strong>. Crie sua senha para começar.</p>

        <div class="form-autenticacao">
            <form action="{{ $action }}" method="post" novalidate>
                @csrf

                <label for="invite-email">E-mail</label>
                <input id="invite-email" type="email" value="{{ $invitation->email }}" class="borda-preta" disabled>

                <label for="invite-name">Seu nome</label>
                <input @invalid('name') id="invite-name" name="name" type="text" placeholder="Seu nome" value="{{ old('name') }}" class="borda-preta" autocomplete="name" autofocus>
                @error('name') <span class="erro-campo" id="{{ \App\Support\FieldError::id('name') }}">{{ $message }}</span> @enderror

                <label for="invite-password">Senha</label>
                <input @invalid('password') id="invite-password" name="password" type="password" placeholder="Senha" class="borda-preta" autocomplete="new-password">
                @error('password') <span class="erro-campo" id="{{ \App\Support\FieldError::id('password') }}">{{ $message }}</span> @enderror

                <label for="invite-password-confirmation">Confirme a senha</label>
                <input id="invite-password-confirmation" name="password_confirmation" type="password" placeholder="Confirme a senha" class="borda-preta" autocomplete="new-password">

                <button type="submit" class="borda-preta">ACEITAR CONVITE</button>
            </form>
        </div>
    </div>
</div>
@endsection
