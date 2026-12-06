<div class="form-autenticacao">
    <form wire:submit="save" novalidate>
        <label for="warehouse-code">Código</label>
        <input @invalid('form.code') id="warehouse-code" type="text" wire:model="form.code" class="borda-preta" maxlength="12" placeholder="MATRIZ" autocomplete="off">
        @error('form.code') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.code') }}">{{ $message }}</span> @enderror

        <label for="warehouse-name">Nome</label>
        <input @invalid('form.name') id="warehouse-name" type="text" wire:model="form.name" class="borda-preta" maxlength="100">
        @error('form.name') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.name') }}">{{ $message }}</span> @enderror

        <label for="warehouse-city">Cidade</label>
        <input @invalid('form.city') id="warehouse-city" type="text" wire:model="form.city" class="borda-preta" maxlength="100">
        @error('form.city') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.city') }}">{{ $message }}</span> @enderror

        <label for="warehouse-state">UF</label>
        <select @invalid('form.state') id="warehouse-state" wire:model="form.state" class="borda-preta">
            <option value="">—</option>
            @foreach ($states as $code => $name)
                <option value="{{ $code }}">{{ $code }} — {{ $name }}</option>
            @endforeach
        </select>
        @error('form.state') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.state') }}">{{ $message }}</span> @enderror

        <button type="submit" class="borda-preta" wire:loading.attr="disabled">SALVAR</button>
    </form>
</div>
