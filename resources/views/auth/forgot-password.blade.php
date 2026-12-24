@extends('site.layouts.app')

@section('titulo', 'Esqueci minha senha')

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Esqueci minha senha</h1>
    </div>

    <div class="informacao-pagina">
        <div class="form-autenticacao">
            @if (session('status'))
                <div class="alerta-sucesso" role="status">{{ session('status') }}</div>
            @endif

            <p>Informe o e-mail da sua conta e enviamos um link para você criar uma nova senha.</p>

            <form action="{{ route('password.email') }}" method="post" novalidate>
                @csrf

                <label for="email">E-mail</label>
                <input @invalid('email') id="email" name="email" type="email" placeholder="E-mail" value="{{ old('email', is_string(request()->query('email')) ? mb_substr(request()->query('email'), 0, 255) : '') }}" maxlength="255" class="borda-preta" autocomplete="username">
                @error('email') <span class="erro-campo" id="{{ \App\Support\FieldError::id('email') }}">{{ $message }}</span> @enderror

                <button type="submit" class="borda-preta">ENVIAR LINK</button>
            </form>

            @guest
                <p>Lembrou? <a href="{{ route('login') }}">Entrar</a></p>
            @endguest
        </div>
    </div>
</div>
@endsection
