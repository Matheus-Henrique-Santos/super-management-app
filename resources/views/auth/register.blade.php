@extends('site.layouts.app')

@section('titulo', 'Criar conta')

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Cadastre a sua empresa</h1>
    </div>

    <div class="informacao-pagina">
        <div class="form-autenticacao">
            <p>Você será o dono da conta e poderá convidar a sua equipe depois.</p>

            <form action="{{ route('register.store') }}" method="post" novalidate>
                @csrf

                <input name="company_name" type="text" placeholder="Nome da empresa" value="{{ old('company_name') }}" maxlength="120" class="borda-preta" autofocus>
                @error('company_name') <span class="erro-campo">{{ $message }}</span> @enderror

                <input name="cnpj" type="text" placeholder="CNPJ (opcional)" value="{{ old('cnpj') }}" maxlength="18" class="borda-preta" inputmode="numeric">
                @error('cnpj') <span class="erro-campo">{{ $message }}</span> @enderror

                <input name="name" type="text" placeholder="Seu nome" value="{{ old('name') }}" maxlength="80" class="borda-preta" autocomplete="name">
                @error('name') <span class="erro-campo">{{ $message }}</span> @enderror

                <input name="email" type="email" placeholder="E-mail" value="{{ old('email') }}" maxlength="120" class="borda-preta" autocomplete="email">
                @error('email') <span class="erro-campo">{{ $message }}</span> @enderror

                <input name="password" type="password" placeholder="Senha (mínimo 8 caracteres)" class="borda-preta" autocomplete="new-password">
                @error('password') <span class="erro-campo">{{ $message }}</span> @enderror

                <input name="password_confirmation" type="password" placeholder="Confirme a senha" class="borda-preta" autocomplete="new-password">

                <button type="submit" class="borda-preta">CRIAR CONTA</button>
            </form>

            <p>Já tem conta? <a href="{{ route('login') }}">Entrar</a></p>
        </div>
    </div>
</div>
@endsection
