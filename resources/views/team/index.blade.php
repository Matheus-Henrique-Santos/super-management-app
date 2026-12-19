@extends('site.layouts.app')

@section('titulo', 'Equipe')

@section('conteudo')
<div class="conteudo-pagina">
    <div class="titulo-pagina">
        <h1>Equipe</h1>
    </div>

    <div class="informacao-pagina">
        @can('manage-api-tokens')
            <p class="acoes-pagina"><a href="{{ route('team.tokens.index') }}" class="botao">Tokens de API</a></p>
        @endcan

        @if (session('status'))
            <div class="alerta-sucesso" role="status">{{ session('status') }}</div>
        @endif
        @error('team')
            <div class="alerta-erro" role="alert">{{ $message }}</div>
        @enderror
        @error('role', 'member')
            <div class="alerta-erro" role="alert">{{ $message }}</div>
        @enderror

        <h2>Membros</h2>
        <x-table-scroll label="Membros">
            <table class="tabela-equipe">
                <thead>
                    <tr><th>Nome</th><th>E-mail</th><th>Papel</th>@if ($canManage)<th>Ações</th>@endif</tr>
                </thead>
                <tbody>
                    @foreach ($members as $member)
                        <tr>
                            <td>{{ $member->name }}@if ($member->is(auth()->user())) (você)@endif</td>
                            <td>{{ $member->email }}</td>
                            <td>
                                @if ($canManage)
                                    <form action="{{ route('team.members.update', $member) }}" method="post">
                                        @csrf
                                        @method('PATCH')
                                        <select name="role" aria-label="Papel de {{ $member->name }}">
                                            @foreach ($roles as $value => $label)
                                                <option value="{{ $value }}" @selected($member->role->value === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <button type="submit">Salvar</button>
                                    </form>
                                @else
                                    {{ $member->role->label() }}
                                @endif
                            </td>
                            @if ($canManage)
                                <td>
                                    <form action="{{ route('team.members.destroy', $member) }}" method="post">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="botao-perigo" data-confirm="Remover {{ $member->name }} da equipe? O acesso é cortado na hora.">Remover</button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-table-scroll>

        <h2>Convites pendentes</h2>
        @if ($invitations->isEmpty())
            <p>Nenhum convite pendente.</p>
        @else
            <x-table-scroll label="Convites pendentes">
                <table class="tabela-equipe">
                    <thead>
                        <tr><th>E-mail</th><th>Papel</th><th>Convidado por</th><th>Expira em</th>@if ($canManage)<th>Ações</th>@endif</tr>
                    </thead>
                    <tbody>
                        @foreach ($invitations as $invitation)
                            <tr>
                                <td>{{ $invitation->email }}</td>
                                <td>{{ $invitation->role->label() }}</td>
                                <td>{{ $invitation->invitedBy?->name ?? '—' }}</td>
                                <td>{{ \App\Support\LocalTime::dateTime($invitation->expires_at) }}</td>
                                @if ($canManage)
                                    <td>
                                        <form action="{{ route('team.invitations.destroy', $invitation) }}" method="post">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="botao-perigo" data-confirm="Cancelar o convite para {{ $invitation->email }}?">Cancelar convite</button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-table-scroll>
        @endif

        @if ($canManage)
            <h2>Convidar pessoa</h2>
            <div class="form-autenticacao">
                <form action="{{ route('team.invitations.store') }}" method="post" novalidate>
                    @csrf

                    <label for="invite-email">E-mail</label>
                    <input @invalid('email') id="invite-email" name="email" type="email" placeholder="E-mail" value="{{ old('email') }}" class="borda-preta" autocomplete="off">
                    @error('email') <span class="erro-campo" id="{{ \App\Support\FieldError::id('email') }}">{{ $message }}</span> @enderror

                    <label for="invite-role">Papel</label>
                    <select @invalid('role') id="invite-role" name="role" class="borda-preta">
                        @foreach ($roles as $value => $label)
                            <option value="{{ $value }}" @selected(old('role', 'operator') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('role') <span class="erro-campo" id="{{ \App\Support\FieldError::id('role') }}">{{ $message }}</span> @enderror

                    <button type="submit" class="borda-preta">ENVIAR CONVITE</button>
                </form>
            </div>
        @endif
    </div>
</div>
@endsection
