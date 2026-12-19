<div @if ($running) wire:poll.2s @endif>
    <form wire:submit="import" class="form-autenticacao" novalidate>
        <p>
            Envie um CSV (até 2 MB, separado por vírgula ou ponto e vírgula) com o cabeçalho
            <code>{{ $columns }}</code>. Produtos são identificados pelo SKU: os que já existem são atualizados,
            os novos são criados. Descrição, dimensões e fornecedores não são alterados.
        </p>

        <label for="import-file">Arquivo CSV</label>
        <input @invalid('file') id="import-file" type="file" wire:model="file" accept=".csv,text/csv" class="borda-preta">
        @error('file') <span class="erro-campo" id="{{ \App\Support\FieldError::id('file') }}">{{ $message }}</span> @enderror

        <button type="submit" class="botao" wire:loading.attr="disabled">Importar</button>
    </form>

    <h2>Importações recentes</h2>

    @if ($imports->isEmpty())
        <p>Nenhuma importação feita ainda.</p>
    @else
        <x-table-scroll label="Importações recentes">
            <table class="tabela-equipe">
                <thead>
                    <tr><th>Arquivo</th><th>Enviado por</th><th>Situação</th><th>Progresso</th><th>Criados</th><th>Atualizados</th><th>Com erro</th><th></th></tr>
                </thead>
                <tbody>
                    @foreach ($imports as $import)
                        <tr wire:key="import-{{ $import->id }}">
                            <td>{{ $import->file_name }}<br><small>{{ \App\Support\LocalTime::dateTime($import->created_at) }}</small></td>
                            <td>{{ $import->user?->name ?? '—' }}</td>
                            <td>{{ $import->status->label() }}</td>
                            <td>
                                <progress max="100" value="{{ $import->progressPercent() }}"></progress>
                                {{ $import->processed_rows }}/{{ $import->total_rows }}
                            </td>
                            <td>{{ $import->created_count }}</td>
                            <td>{{ $import->updated_count }}</td>
                            <td>{{ $import->failed_count }}</td>
                            <td>
                                @if ($import->failed_count > 0)
                                    <button type="button" wire:click="showErrors({{ $import->id }})">Ver erros</button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-table-scroll>
    @endif

    @if ($selected !== null && $importErrors->isNotEmpty())
        <h2>Erros de {{ $selected->file_name }}</h2>

        <x-table-scroll label="Erros da importação">
            <table class="tabela-equipe">
                <thead>
                    <tr><th>Linha</th><th>Coluna</th><th>Problema</th></tr>
                </thead>
                <tbody>
                    @foreach ($importErrors as $error)
                        <tr wire:key="import-error-{{ $error->id }}">
                            <td>{{ $error->line }}</td>
                            <td>{{ $error->field ?? '—' }}</td>
                            <td>{{ $error->message }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-table-scroll>

        @if ($selected->failed_count > $importErrors->count())
            <p><small>Mostrando os primeiros {{ $importErrors->count() }} erros.</small></p>
        @endif
    @endif
</div>
