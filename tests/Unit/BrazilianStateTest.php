<?php

use App\Enums\BrazilianState;

it('lists the 27 federative units with their names', function () {
    $options = BrazilianState::options();

    expect($options)->toHaveCount(27)
        ->and($options['SP'])->toBe('São Paulo')
        ->and($options['DF'])->toBe('Distrito Federal')
        ->and(BrazilianState::tryFrom('XX'))->toBeNull();
});
