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

                <input name="email" type="email" placeholder="E-mail" value="{{ old('email') }}" class="borda-preta" autocomplete="email" autofocus>
                @error('email') <span class="erro-campo">{{ $message }}</span> @enderror

                <input name="password" type="password" placeholder="Senha" class="borda-preta" autocomplete="current-password">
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
