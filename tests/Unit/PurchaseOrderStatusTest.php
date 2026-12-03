<?php

use App\Enums\PurchaseOrderStatus as Status;

it('allows only the transitions of the purchase order life cycle', function (Status $from, Status $to, bool $allowed) {
    expect($from->canTransitionTo($to))->toBe($allowed);
})->with([
    'draft → submitted' => [Status::Draft, Status::Submitted, true],
    'draft → cancelled' => [Status::Draft, Status::Cancelled, true],
    'draft → received' => [Status::Draft, Status::Received, false],
    'draft → partially received' => [Status::Draft, Status::PartiallyReceived, false],
    'submitted → partially received' => [Status::Submitted, Status::PartiallyReceived, true],
    'submitted → received' => [Status::Submitted, Status::Received, true],
    'submitted → cancelled' => [Status::Submitted, Status::Cancelled, true],
    'submitted → draft' => [Status::Submitted, Status::Draft, false],
    'partially received → received' => [Status::PartiallyReceived, Status::Received, true],
    'partially received → cancelled' => [Status::PartiallyReceived, Status::Cancelled, true],
    'partially received → submitted' => [Status::PartiallyReceived, Status::Submitted, false],
    'received → cancelled' => [Status::Received, Status::Cancelled, false],
    'cancelled → submitted' => [Status::Cancelled, Status::Submitted, false],
    'cancelled → draft' => [Status::Cancelled, Status::Draft, false],
]);

it('never allows staying in the same status as a transition', function (Status $status) {
    expect($status->canTransitionTo($status))->toBeFalse();
})->with(Status::cases());

it('treats received and cancelled as final', function () {
    $final = array_values(array_filter(Status::cases(), fn (Status $status) => $status->isFinal()));

    expect($final)->toBe([Status::Received, Status::Cancelled]);
});

it('only receives goods on submitted or partially received orders', function () {
    $receiving = array_values(array_filter(Status::cases(), fn (Status $status) => $status->canReceive()));

    expect($receiving)->toBe([Status::Submitted, Status::PartiallyReceived])
        ->and(Status::Submitted->isOpen())->toBeTrue()
        ->and(Status::Draft->isOpen())->toBeFalse();
});

it('has a Portuguese label for every status', function () {
    expect(Status::options())->toBe([
        'draft' => 'Rascunho',
        'submitted' => 'Enviado',
        'partially_received' => 'Recebido parcialmente',
        'received' => 'Recebido',
        'cancelled' => 'Cancelado',
    ]);
});
