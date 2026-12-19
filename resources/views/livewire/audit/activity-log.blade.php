<div>
    <div class="barra-filtros">
        <label>
            Quem
            <select wire:model.live="member" aria-label="Filtrar por usuário">
                <option value="">Todos</option>
                @foreach ($members as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
                <option value="sistema">Sistema</option>
            </select>
        </label>

        <label>
            Registro
            <select wire:model.live="subject" aria-label="Filtrar por tipo de registro">
                <option value="">Todos</option>
                @foreach ($subjects as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>

        <label>De <input type="date" wire:model.live="from"></label>
        <label>Até <input type="date" wire:model.live="until"></label>

        <button type="button" wire:click="clearFilters">Limpar filtros</button>

        <span class="carregando" wire:loading role="status">Atualizando…</span>
    </div>

    @if ($activities->isEmpty())
        <p>Nenhuma atividade encontrada.</p>
    @else
        <x-table-scroll label="Atividades">
            <table wire:loading.class="lista-carregando" class="tabela-equipe tabela-auditoria">
                <thead>
                    <tr><th>Quando</th><th>Quem</th><th>O quê</th><th>Alterações</th></tr>
                </thead>
                <tbody>
                    @foreach ($activities as $activity)
                        <tr wire:key="activity-{{ $activity->id }}">
                            <td>{{ \App\Support\LocalTime::dateTime($activity->created_at) }}</td>
                            <td>{{ $activity->actorName() }}</td>
                            <td>
                                {{ $activity->action->label() }} {{ mb_strtolower($activity->subject_type->label()) }}
                                <br><small>{{ $activity->subject_label }}</small>
                            </td>
                            <td>
                                @php($fields = $activity->changedFields($references))
                                @if ($fields === [])
                                    —
                                @else
                                    <ul class="lista-alteracoes">
                                        @foreach ($fields as $field)
                                            <li>
                                                <strong>{{ $field['field'] }}:</strong>
                                                @if ($activity->action === \App\Enums\AuditAction::Updated)
                                                    {{ $field['before'] }} → {{ $field['after'] }}
                                                @elseif ($activity->action === \App\Enums\AuditAction::Deleted)
                                                    {{ $field['before'] }}
                                                @else
                                                    {{ $field['after'] }}
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-table-scroll>

        {{ $activities->links('pagination.lista') }}
    @endif
</div>
