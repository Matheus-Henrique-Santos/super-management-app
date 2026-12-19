@extends('site.layouts.app')

@section('titulo', 'Tokens de API')

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Tokens de API</h1>
    </div>

    <div class="informacao-pagina">
        <p class="acoes-pagina"><a href="{{ route('team.index') }}">&larr; Voltar para a equipe</a></p>

        @if (session('status'))
            <div class="alerta-sucesso" role="status">{{ session('status') }}</div>
        @endif

        @if (session('plainTextToken'))
            <div class="token-gerado" role="alert">
                Envie no cabeçalho <strong>Authorization: Bearer &lt;token&gt;</strong> das chamadas a <strong>/api/v1</strong>.
                <code>{{ session('plainTextToken') }}</code>
            </div>
        @endif

        <h2>Tokens ativos</h2>
        @if ($tokens->isEmpty())
            <p>Nenhum token emitido. Integrações (ERP, planilhas, scripts) acessam a API com um token criado aqui.</p>
        @else
            <x-table-scroll label="Tokens ativos">
                <table class="tabela-equipe">
                    <thead>
                        <tr><th>Nome</th><th>Permissões</th><th>Criado por</th><th>Último uso</th><th>Expira em</th><th>Ações</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($tokens as $token)
                            <tr>
                                <td>{{ $token->name }}</td>
                                <td>
                                    <ul class="lista-permissoes">
                                        @foreach (\App\Enums\ApiAbility::labels($token->abilities ?? []) as $label)
                                            <li>{{ $label }}</li>
                                        @endforeach
                                    </ul>
                                </td>
                                <td>{{ $token->tokenable?->name ?? '—' }}</td>
                                <td>{{ \App\Support\LocalTime::dateTime($token->last_used_at, 'Nunca') }}</td>
                                <td>{{ \App\Support\LocalTime::dateTime($token->expires_at, 'Não expira') }}</td>
                                <td>
                                    <form action="{{ route('team.tokens.destroy', $token) }}" method="post">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="botao-perigo" data-confirm="Revogar o token {{ $token->name }}? As integrações que o usam param na hora.">Revogar</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-table-scroll>
        @endif

        <h2>Novo token</h2>
        <div class="form-autenticacao">
            <form action="{{ route('team.tokens.store') }}" method="post" novalidate>
                @csrf

                <label for="token-name">Nome do token</label>
                <input @invalid('name') id="token-name" name="name" type="text" placeholder="Nome (ex.: ERP da matriz)" value="{{ old('name') }}" class="borda-preta" maxlength="60" autocomplete="off">
                @error('name') <span class="erro-campo" id="{{ \App\Support\FieldError::id('name') }}">{{ $message }}</span> @enderror

                <fieldset>
                    <legend>Permissões</legend>
                    @foreach ($abilities as $value => $label)
                        <label class="opcao-marcavel">
                            <input type="checkbox" name="abilities[]" value="{{ $value }}" @checked(in_array($value, old('abilities', []), true))>
                            {{ $label }} <small>({{ $value }})</small>
                        </label>
                    @endforeach
                </fieldset>
                @error('abilities') <span class="erro-campo" id="{{ \App\Support\FieldError::id('abilities') }}">{{ $message }}</span> @enderror
                @error('abilities.*') <span class="erro-campo" id="{{ \App\Support\FieldError::id('abilities.*') }}">{{ $message }}</span> @enderror

                <label for="token-expiry">Validade</label>
                <select @invalid('expires_in_days') id="token-expiry" name="expires_in_days" class="borda-preta">
                    <option value="">Não expira</option>
                    @foreach ($expiryOptions as $days)
                        <option value="{{ $days }}" @selected((string) old('expires_in_days', '90') === (string) $days)>Expira em {{ $days }} dias</option>
                    @endforeach
                </select>
                @error('expires_in_days') <span class="erro-campo" id="{{ \App\Support\FieldError::id('expires_in_days') }}">{{ $message }}</span> @enderror

                <button type="submit" class="borda-preta">CRIAR TOKEN</button>
            </form>
        </div>
    </div>
</div>
@endsection
