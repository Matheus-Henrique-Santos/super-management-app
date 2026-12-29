@extends('site.layouts.app')

@section('titulo', 'Nova senha')

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Criar nova senha</h1>
    </div>

    <div class="informacao-pagina">
        <div class="form-autenticacao">
            @if ($expired)
                {{-- Same answer for an expired link, a used one and an e-mail without an account. --}}
                <div class="alerta-erro" role="alert">
                    Este link não vale mais: ele vence em {{ config('auth.passwords.users.expire') }} minutos e só pode ser usado uma vez.
                </div>

                <p><a class="botao" href="{{ route('password.request', array_filter(['email' => $email])) }}">Pedir outro link</a></p>
            @else
                <form action="{{ route('password.update') }}" method="post" novalidate>
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">

                    <label for="email">E-mail</label>
                    <input @invalid('email') id="email" name="email" type="email" value="{{ old('email', $email) }}" maxlength="255" class="borda-preta" autocomplete="username">
                    @error('email') <span class="erro-campo" id="{{ \App\Support\FieldError::id('email') }}">{{ $message }}</span> @enderror

                    <label for="password">Nova senha</label>
                    <input @invalid('password') id="password" name="password" type="password" placeholder="Mínimo de 8 caracteres" class="borda-preta" autocomplete="new-password">
                    @error('password') <span class="erro-campo" id="{{ \App\Support\FieldError::id('password') }}">{{ $message }}</span> @enderror

                    <label for="password_confirmation">Confirme a nova senha</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" class="borda-preta" autocomplete="new-password">

                    {{-- Shown to everyone: the page does not know, and must not tell, whose link this is. --}}
                    <label class="lembrar">
                        <input @invalid('revoke_api_tokens') name="revoke_api_tokens" type="checkbox" value="1" @checked(old('revoke_api_tokens'))>
                        Revogar também os tokens de API que eu emiti (só para donos da empresa; as integrações que os usam param)
                    </label>
                    @error('revoke_api_tokens') <span class="erro-campo" id="{{ \App\Support\FieldError::id('revoke_api_tokens') }}">{{ $message }}</span> @enderror

                    <button type="submit" class="borda-preta">SALVAR NOVA SENHA</button>
                </form>

                <p>O link não funciona? <a href="{{ route('password.request', array_filter(['email' => $email])) }}">Pedir outro</a></p>
            @endif
        </div>
    </div>
</div>
@endsection
