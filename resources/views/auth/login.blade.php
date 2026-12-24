@extends('site.layouts.app')

@section('titulo', 'Entrar')

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Entrar</h1>
    </div>

    <div class="informacao-pagina">
        <div class="form-autenticacao">
            @if (session('status'))
                <div class="alerta-sucesso" role="status">{{ session('status') }}</div>
            @endif

            <form action="{{ route('login.store') }}" method="post" novalidate>
                @csrf

                <label for="login">E-mail ou usuário</label>
                <input @invalid('login') id="login" name="login" type="text" placeholder="E-mail ou usuário" value="{{ old('login') }}" class="borda-preta" autocomplete="username" autocapitalize="none" spellcheck="false" @if (old('login') === null || $errors->has('login')) autofocus @endif>
                @error('login') <span class="erro-campo" id="{{ \App\Support\FieldError::id('login') }}">{{ $message }}</span> @enderror

                <label for="password">Senha</label>
                <input @invalid('password') id="password" name="password" type="password" placeholder="Senha" class="borda-preta" autocomplete="current-password" @if (old('login') !== null && ! $errors->has('login')) autofocus @endif>
                @error('password') <span class="erro-campo" id="{{ \App\Support\FieldError::id('password') }}">{{ $message }}</span> @enderror

                <label class="lembrar">
                    <input name="remember" type="checkbox" value="1" @checked(old('remember'))> Manter conectado
                </label>

                <button type="submit" class="borda-preta">ENTRAR</button>
            </form>

            <p><a href="{{ route('password.request') }}">Esqueci minha senha</a></p>
            <p>Ainda não tem conta? <a href="{{ route('register') }}">Cadastre a sua empresa</a></p>
        </div>
    </div>
</div>
@endsection
