<div class="form-autenticacao">
    <form wire:submit="save" novalidate>
        <label for="product-sku">SKU</label>
        <input @invalid('form.sku') id="product-sku" type="text" wire:model="form.sku" class="borda-preta" maxlength="40" autocomplete="off">
        @error('form.sku') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.sku') }}">{{ $message }}</span> @enderror

        <label for="product-name">Nome</label>
        <input @invalid('form.name') id="product-name" type="text" wire:model="form.name" class="borda-preta" maxlength="150">
        @error('form.name') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.name') }}">{{ $message }}</span> @enderror

        <label for="product-description">Descrição</label>
        <textarea @invalid('form.description') id="product-description" wire:model="form.description" class="borda-preta" rows="3" maxlength="2000"></textarea>
        @error('form.description') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.description') }}">{{ $message }}</span> @enderror

        <label for="product-unit">Unidade</label>
        <select @invalid('form.unit') id="product-unit" wire:model="form.unit" class="borda-preta">
            @foreach ($units as $code => $label)
                <option value="{{ $code }}">{{ $label }}</option>
            @endforeach
        </select>
        @error('form.unit') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.unit') }}">{{ $message }}</span> @enderror

        <label for="product-price">Preço de venda (R$)</label>
        <input @invalid('form.price') id="product-price" type="text" inputmode="decimal" wire:model="form.price" class="borda-preta" placeholder="0,00">
        @error('form.price') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.price') }}">{{ $message }}</span> @enderror

        <label for="product-min-stock">Estoque mínimo</label>
        <input @invalid('form.minStock') id="product-min-stock" type="text" inputmode="numeric" wire:model="form.minStock" class="borda-preta">
        @error('form.minStock') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.minStock') }}">{{ $message }}</span> @enderror

        <label for="product-max-stock">Estoque máximo (opcional)</label>
        <input @invalid('form.maxStock') id="product-max-stock" type="text" inputmode="numeric" wire:model="form.maxStock" class="borda-preta">
        @error('form.maxStock') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.maxStock') }}">{{ $message }}</span> @enderror

        <fieldset>
            <legend>Dimensões e peso (opcional)</legend>

            <label for="product-length">Comprimento (mm)</label>
            <input @invalid('form.lengthMm') id="product-length" type="text" inputmode="numeric" wire:model="form.lengthMm" class="borda-preta">
            @error('form.lengthMm') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.lengthMm') }}">{{ $message }}</span> @enderror

            <label for="product-width">Largura (mm)</label>
            <input @invalid('form.widthMm') id="product-width" type="text" inputmode="numeric" wire:model="form.widthMm" class="borda-preta">
            @error('form.widthMm') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.widthMm') }}">{{ $message }}</span> @enderror

            <label for="product-height">Altura (mm)</label>
            <input @invalid('form.heightMm') id="product-height" type="text" inputmode="numeric" wire:model="form.heightMm" class="borda-preta">
            @error('form.heightMm') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.heightMm') }}">{{ $message }}</span> @enderror

            <label for="product-weight">Peso (g)</label>
            <input @invalid('form.weightG') id="product-weight" type="text" inputmode="numeric" wire:model="form.weightG" class="borda-preta">
            @error('form.weightG') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.weightG') }}">{{ $message }}</span> @enderror
        </fieldset>

        <fieldset>
            <legend>Fornecedores</legend>

            @if ($suppliers->isEmpty())
                <p>Nenhum fornecedor ativo. <a href="{{ route('suppliers.create') }}">Cadastre um fornecedor</a> para registrar custos.</p>
            @endif

            @foreach ($form->supplierLinks as $index => $link)
                <div class="linha-fornecedor" wire:key="supplier-link-{{ $index }}">
                    <label for="link-supplier-{{ $index }}">Fornecedor</label>
                    <select @invalid("form.supplierLinks.{$index}.supplierId") id="link-supplier-{{ $index }}" wire:model="form.supplierLinks.{{ $index }}.supplierId" class="borda-preta">
                        <option value="">—</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}">{{ $supplier->displayName() }}</option>
                        @endforeach
                    </select>
                    @error("form.supplierLinks.{$index}.supplierId") <span class="erro-campo" id="{{ \App\Support\FieldError::id("form.supplierLinks.{$index}.supplierId") }}">{{ $message }}</span> @enderror

                    <label for="link-cost-{{ $index }}">Custo (R$)</label>
                    <input @invalid("form.supplierLinks.{$index}.cost") id="link-cost-{{ $index }}" type="text" inputmode="decimal" wire:model="form.supplierLinks.{{ $index }}.cost" class="borda-preta" placeholder="0,00">
                    @error("form.supplierLinks.{$index}.cost") <span class="erro-campo" id="{{ \App\Support\FieldError::id("form.supplierLinks.{$index}.cost") }}">{{ $message }}</span> @enderror

                    <label for="link-lead-{{ $index }}">Prazo de entrega (dias)</label>
                    <input @invalid("form.supplierLinks.{$index}.leadTimeDays") id="link-lead-{{ $index }}" type="text" inputmode="numeric" wire:model="form.supplierLinks.{{ $index }}.leadTimeDays" class="borda-preta">
                    @error("form.supplierLinks.{$index}.leadTimeDays") <span class="erro-campo" id="{{ \App\Support\FieldError::id("form.supplierLinks.{$index}.leadTimeDays") }}">{{ $message }}</span> @enderror

                    <label for="link-sku-{{ $index }}">Código no fornecedor (opcional)</label>
                    <input @invalid("form.supplierLinks.{$index}.supplierSku") id="link-sku-{{ $index }}" type="text" wire:model="form.supplierLinks.{{ $index }}.supplierSku" class="borda-preta" maxlength="60">
                    @error("form.supplierLinks.{$index}.supplierSku") <span class="erro-campo" id="{{ \App\Support\FieldError::id("form.supplierLinks.{$index}.supplierSku") }}">{{ $message }}</span> @enderror

                    <button type="button" wire:click="removeSupplierLink({{ $index }})">Remover fornecedor</button>
                </div>
            @endforeach

            @if ($suppliers->isNotEmpty() && count($form->supplierLinks) < $maxSuppliers)
                <button type="button" wire:click="addSupplierLink">Adicionar fornecedor</button>
            @endif
        </fieldset>

        <button type="submit" class="borda-preta" wire:loading.attr="disabled">SALVAR</button>
    </form>
</div>
