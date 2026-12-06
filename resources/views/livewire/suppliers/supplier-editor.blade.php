<div class="form-autenticacao">
    <form wire:submit="save" novalidate>
        <label for="supplier-name">Razão social</label>
        <input @invalid('form.name') id="supplier-name" type="text" wire:model="form.name" class="borda-preta" maxlength="150">
        @error('form.name') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.name') }}">{{ $message }}</span> @enderror

        <label for="supplier-trade-name">Nome fantasia</label>
        <input @invalid('form.tradeName') id="supplier-trade-name" type="text" wire:model="form.tradeName" class="borda-preta" maxlength="150">
        @error('form.tradeName') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.tradeName') }}">{{ $message }}</span> @enderror

        <label for="supplier-cnpj">CNPJ</label>
        <input @invalid('form.cnpj') id="supplier-cnpj" type="text" wire:model="form.cnpj" class="borda-preta" placeholder="00.000.000/0000-00" autocomplete="off">
        @error('form.cnpj') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.cnpj') }}">{{ $message }}</span> @enderror

        <label for="supplier-email">E-mail</label>
        <input @invalid('form.email') id="supplier-email" type="email" wire:model="form.email" class="borda-preta">
        @error('form.email') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.email') }}">{{ $message }}</span> @enderror

        <label for="supplier-phone">Telefone</label>
        <input @invalid('form.phone') id="supplier-phone" type="text" wire:model="form.phone" class="borda-preta" maxlength="20">
        @error('form.phone') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.phone') }}">{{ $message }}</span> @enderror

        <label for="supplier-city">Cidade</label>
        <input @invalid('form.city') id="supplier-city" type="text" wire:model="form.city" class="borda-preta" maxlength="100">
        @error('form.city') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.city') }}">{{ $message }}</span> @enderror

        <label for="supplier-state">UF</label>
        <select @invalid('form.state') id="supplier-state" wire:model="form.state" class="borda-preta">
            <option value="">—</option>
            @foreach ($states as $code => $name)
                <option value="{{ $code }}">{{ $code }} — {{ $name }}</option>
            @endforeach
        </select>
        @error('form.state') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.state') }}">{{ $message }}</span> @enderror

        <button type="submit" class="borda-preta" wire:loading.attr="disabled">SALVAR</button>
    </form>
</div>
