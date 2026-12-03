<div class="form-autenticacao">
    <form wire:submit="save" novalidate>
        <label for="supplier-name">Razão social</label>
        <input id="supplier-name" type="text" wire:model="form.name" class="borda-preta" maxlength="150">
        @error('form.name') <span class="erro-campo">{{ $message }}</span> @enderror

        <label for="supplier-trade-name">Nome fantasia</label>
        <input id="supplier-trade-name" type="text" wire:model="form.tradeName" class="borda-preta" maxlength="150">
        @error('form.tradeName') <span class="erro-campo">{{ $message }}</span> @enderror

        <label for="supplier-cnpj">CNPJ</label>
        <input id="supplier-cnpj" type="text" wire:model="form.cnpj" class="borda-preta" placeholder="00.000.000/0000-00" autocomplete="off">
        @error('form.cnpj') <span class="erro-campo">{{ $message }}</span> @enderror

        <label for="supplier-email">E-mail</label>
        <input id="supplier-email" type="email" wire:model="form.email" class="borda-preta">
        @error('form.email') <span class="erro-campo">{{ $message }}</span> @enderror

        <label for="supplier-phone">Telefone</label>
        <input id="supplier-phone" type="text" wire:model="form.phone" class="borda-preta" maxlength="20">
        @error('form.phone') <span class="erro-campo">{{ $message }}</span> @enderror

        <label for="supplier-city">Cidade</label>
        <input id="supplier-city" type="text" wire:model="form.city" class="borda-preta" maxlength="100">
        @error('form.city') <span class="erro-campo">{{ $message }}</span> @enderror

        <label for="supplier-state">UF</label>
        <select id="supplier-state" wire:model="form.state" class="borda-preta">
            <option value="">—</option>
            @foreach ($states as $code => $name)
                <option value="{{ $code }}">{{ $code }} — {{ $name }}</option>
            @endforeach
        </select>
        @error('form.state') <span class="erro-campo">{{ $message }}</span> @enderror

        <button type="submit" class="borda-preta" wire:loading.attr="disabled">SALVAR</button>
    </form>
</div>
