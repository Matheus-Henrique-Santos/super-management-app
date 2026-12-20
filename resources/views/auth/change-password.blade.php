@extends('site.layouts.app')

@section('titulo', 'Trocar senha')

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Trocar senha</h1>
    </div>

    <div class="informacao-pagina">
        <div class="form-autenticacao">
            @if (session('status'))
                <div class="alerta-sucesso" role="status">{{ session('status') }}</div>
            @endif

            <p>Ao trocar, os outros aparelhos em que você entrou são desconectados.</p>

            <form action="{{ route('account.password.update') }}" method="post" novalidate>
                @csrf
                @method('PUT')
                {{-- Tells password managers which account the new password belongs to. --}}
                <input type="text" name="username" value="{{ auth()->user()?->email }}" autocomplete="username" hidden>

                <label for="current_password">Senha atual</label>
                <input @invalid('current_password') id="current_password" name="current_password" type="password" class="borda-preta" autocomplete="current-password">
                @error('current_password') <span class="erro-campo" id="{{ \App\Support\FieldError::id('current_password') }}">{{ $message }}</span> @enderror

                <label for="password">Nova senha</label>
                <input @invalid('password') id="password" name="password" type="password" placeholder="Mínimo de 8 caracteres" class="borda-preta" autocomplete="new-password">
                @error('password') <span class="erro-campo" id="{{ \App\Support\FieldError::id('password') }}">{{ $message }}</span> @enderror

                <label for="password_confirmation">Confirme a nova senha</label>
                <input id="password_confirmation" name="password_confirmation" type="password" class="borda-preta" autocomplete="new-password">

                <button type="submit" class="borda-preta">TROCAR SENHA</button>
            </form>

            <p><a href="{{ route('password.request') }}">Esqueci minha senha atual</a></p>
        </div>
    </div>
</div>
@endsection
