<?php

use App\Enums\StockMovementType;
use App\Enums\StockOperation;

it('offers the four operations of the stock screen', function () {
    expect(StockOperation::options())->toBe([
        'receipt' => 'Entrada',
        'issue' => 'Saída',
        'transfer' => 'Transferência entre filiais',
        'adjustment' => 'Ajuste de inventário',
    ]);
});

it('tells transfer legs apart from the other movement types', function () {
    expect(StockMovementType::TransferOut->isTransfer())->toBeTrue()
        ->and(StockMovementType::TransferIn->isTransfer())->toBeTrue()
        ->and(StockMovementType::Receipt->isTransfer())->toBeFalse()
        ->and(StockMovementType::Adjustment->label())->toBe('Ajuste de inventário');
});
