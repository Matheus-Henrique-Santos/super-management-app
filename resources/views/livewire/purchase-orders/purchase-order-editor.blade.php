<div class="form-autenticacao">
    <form wire:submit="save" novalidate>
        <label for="order-supplier">Fornecedor</label>
        <select @invalid('form.supplierId') id="order-supplier" wire:model.live="form.supplierId" class="borda-preta">
            <option value="">—</option>
            @foreach ($suppliers as $supplier)
                <option value="{{ $supplier->id }}">{{ $supplier->displayName() }}</option>
            @endforeach
        </select>
        @error('form.supplierId') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.supplierId') }}">{{ $message }}</span> @enderror

        <label for="order-warehouse">Entregar na filial</label>
        <select @invalid('form.warehouseId') id="order-warehouse" wire:model="form.warehouseId" class="borda-preta">
            <option value="">—</option>
            @foreach ($warehouses as $warehouse)
                <option value="{{ $warehouse->id }}">{{ $warehouse->label() }}</option>
            @endforeach
        </select>
        @error('form.warehouseId') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.warehouseId') }}">{{ $message }}</span> @enderror

        <label for="order-expected">Previsão de entrega (opcional)</label>
        <input @invalid('form.expectedOn') id="order-expected" type="date" wire:model="form.expectedOn" class="borda-preta">
        <small>Em branco, o prazo de entrega cadastrado com o fornecedor define a data quando o pedido for enviado.</small>
        @error('form.expectedOn') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.expectedOn') }}">{{ $message }}</span> @enderror

        <fieldset>
            <legend>Produtos</legend>

            @error('form.lines') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.lines') }}">{{ $message }}</span> @enderror

            @foreach ($form->lines as $index => $line)
                @php($registered = $supplierCosts[(int) $line['productId']] ?? null)
                <div class="linha-fornecedor" wire:key="order-line-{{ $index }}">
                    <label for="line-product-{{ $index }}">Produto</label>
                    <select @invalid("form.lines.{$index}.productId") id="line-product-{{ $index }}" wire:model.live="form.lines.{{ $index }}.productId" class="borda-preta">
                        <option value="">—</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}">{{ $product->sku }} — {{ $product->name }} ({{ $product->unit->value }})</option>
                        @endforeach
                    </select>
                    @error("form.lines.{$index}.productId") <span class="erro-campo" id="{{ \App\Support\FieldError::id("form.lines.{$index}.productId") }}">{{ $message }}</span> @enderror

                    <label for="line-quantity-{{ $index }}">Quantidade</label>
                    <input @invalid("form.lines.{$index}.quantity") id="line-quantity-{{ $index }}" type="text" inputmode="numeric" wire:model="form.lines.{{ $index }}.quantity" class="borda-preta">
                    @error("form.lines.{$index}.quantity") <span class="erro-campo" id="{{ \App\Support\FieldError::id("form.lines.{$index}.quantity") }}">{{ $message }}</span> @enderror

                    <label for="line-cost-{{ $index }}">Custo unitário (R$)</label>
                    <input @invalid("form.lines.{$index}.unitCost") id="line-cost-{{ $index }}" type="text" inputmode="decimal" wire:model="form.lines.{{ $index }}.unitCost" class="borda-preta"
                        placeholder="{{ $registered !== null ? \App\Support\Money::fromCents($registered)->toInput() : '0,00' }}">
                    @if ($registered !== null)
                        <small>Em branco usa o custo cadastrado com o fornecedor: {{ \App\Support\Money::fromCents($registered)->format() }}.</small>
                    @endif
                    @error("form.lines.{$index}.unitCost") <span class="erro-campo" id="{{ \App\Support\FieldError::id("form.lines.{$index}.unitCost") }}">{{ $message }}</span> @enderror

                    @if (count($form->lines) > 1)
                        <button type="button" wire:click="removeLine({{ $index }})" class="borda-preta">Remover</button>
                    @endif
                </div>
            @endforeach

            @if (count($form->lines) < $maxLines)
                <button type="button" wire:click="addLine" class="borda-preta">Adicionar produto</button>
            @endif
        </fieldset>

        <label for="order-notes">Observações (opcional)</label>
        <textarea @invalid('form.notes') id="order-notes" wire:model="form.notes" class="borda-preta" rows="3" maxlength="1000"></textarea>
        @error('form.notes') <span class="erro-campo" id="{{ \App\Support\FieldError::id('form.notes') }}">{{ $message }}</span> @enderror

        <button type="submit" class="borda-preta" wire:loading.attr="disabled">CRIAR RASCUNHO</button>
    </form>
</div>
