<?php

use App\Enums\ContactReason;

it('has a Portuguese label for every reason', function (ContactReason $reason, string $label) {
    expect($reason->label())->toBe($label);
})->with([
    [ContactReason::Question, 'Dúvida'],
    [ContactReason::Compliment, 'Elogio'],
    [ContactReason::Complaint, 'Reclamação'],
]);

it('stores stable slugs instead of positional integers', function () {
    expect(array_column(ContactReason::cases(), 'value'))
        ->toBe(['duvida', 'elogio', 'reclamacao']);
});
