<?php

use App\Support\Money;

it('parses amounts typed in Brazilian notation', function (string $input, int $cents) {
    expect(Money::parse($input)->cents)->toBe($cents);
})->with([
    'integer' => ['12', 1200],
    'one decimal' => ['12,5', 1250],
    'two decimals' => ['12,50', 1250],
    'thousands' => ['1.234,56', 123456],
    'millions' => ['1.234.567', 123456700],
    'thousands without separator' => ['1234,56', 123456],
    'pasted with a dot' => ['19.90', 1990],
    'currency symbol and spaces' => [' R$ 7,05 ', 705],
    'zero' => ['0,00', 0],
    'leading zeros' => ['007,10', 710],
]);

it('rejects what is not an amount', function (string $input) {
    expect(Money::tryParse($input))->toBeNull();
})->with([
    'empty' => [''],
    'negative' => ['-5,00'],
    'three decimals' => ['1,234'],
    'misplaced thousands' => ['12.34,00'],
    'letters' => ['doze'],
    'two commas' => ['1,2,3'],
    'too large' => ['99999999999999999'],
]);

it('throws when parsing an invalid amount', function () {
    Money::parse('abc');
})->throws(InvalidArgumentException::class);

it('never holds a negative amount', function () {
    Money::fromCents(-1);
})->throws(InvalidArgumentException::class);

it('formats in reais', function () {
    expect(Money::fromCents(123456)->format())->toBe('R$ 1.234,56')
        ->and(Money::fromCents(5)->toInput())->toBe('0,05')
        ->and((string) Money::zero())->toBe('R$ 0,00')
        ->and(json_encode(Money::fromCents(990)))->toBe('{"cents":990,"formatted":"R$ 9,90"}');
});

it('does exact arithmetic', function () {
    $price = Money::fromCents(1990);

    expect($price->multiply(3)->cents)->toBe(5970)
        ->and($price->add(Money::fromCents(10))->equals(Money::fromCents(2000)))->toBeTrue()
        ->and(Money::zero()->isZero())->toBeTrue();
});

it('round-trips through the edit form', function (int $cents) {
    expect(Money::parse(Money::fromCents($cents)->toInput())->cents)->toBe($cents);
})->with([0, 1, 99, 100, 123456, 987654321]);

it('holds sums above what can be typed, to the cent', function () {
    expect(Money::fromCents(Money::MAX_CENTS * 5000 + 1)->format())->toBe('R$ 50.000.000.000.000.000,01')
        ->and(Money::fromCents(Money::MAX_CENTS)->multiply(2)->cents)->toBe(2 * Money::MAX_CENTS);
});

it('refuses a product that does not fit in an integer', function () {
    Money::fromCents(Money::MAX_CENTS)->multiply(1_000_000);
})->throws(InvalidArgumentException::class);
