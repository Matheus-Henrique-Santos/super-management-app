@extends('site.layouts.app')

@section('titulo', 'Entrar')

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Entrar</h1>
    </div>

    <div class="informacao-pagina">
        <div class="form-autenticacao">
            <form action="{{ route('login.store') }}" method="post" novalidate>
                @csrf

                <label for="login" class="sr-only">E-mail ou usuário</label>
                <input id="login" name="login" type="text" placeholder="E-mail ou usuário" value="{{ old('login') }}" class="borda-preta" autocomplete="username" autocapitalize="none" spellcheck="false" autofocus>
                @error('login') <span class="erro-campo">{{ $message }}</span> @enderror

                <label for="password" class="sr-only">Senha</label>
                <input id="password" name="password" type="password" placeholder="Senha" class="borda-preta" autocomplete="current-password">
                @error('password') <span class="erro-campo">{{ $message }}</span> @enderror

                <label class="lembrar">
                    <input name="remember" type="checkbox" value="1" @checked(old('remember'))> Manter conectado
                </label>

                <button type="submit" class="borda-preta">ENTRAR</button>
            </form>

            <p>Ainda não tem conta? <a href="{{ route('register') }}">Cadastre a sua empresa</a></p>
        </div>
    </div>
</div>
@endsection
