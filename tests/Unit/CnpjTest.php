<?php

use App\Rules\ValidCnpj;
use App\Support\Cnpj;
use Illuminate\Support\Facades\Validator;

it('accepts valid CNPJs with or without punctuation', function (string $input, string $normalized) {
    expect(Cnpj::isValid($input))->toBeTrue()
        ->and(Cnpj::fromString($input)->value)->toBe($normalized);
})->with([
    'formatted' => ['11.222.333/0001-81', '11222333000181'],
    'digits only' => ['11444777000161', '11444777000161'],
    'with spaces' => [' 00.000.000/0001-91 ', '00000000000191'],
    'alphanumeric (official example)' => ['12.ABC.345/01DE-35', '12ABC34501DE35'],
    'alphanumeric lowercase' => ['12abc34501de35', '12ABC34501DE35'],
]);

it('rejects invalid CNPJs', function (string $input) {
    expect(Cnpj::isValid($input))->toBeFalse()
        ->and(Cnpj::tryFrom($input))->toBeNull();
})->with([
    'wrong first check digit' => ['11.222.333/0001-91'],
    'wrong second check digit' => ['11.222.333/0001-80'],
    'wrong alphanumeric check digits' => ['12.ABC.345/01DE-36'],
    'letters in the check digits' => ['12ABC34501DEA5'],
    'too short' => ['1122233300018'],
    'too long' => ['112223330001811'],
    'empty' => [''],
    'symbols' => ['11#222$333/0001-81'],
    'all zeros' => ['00.000.000/0000-00'],
    'all ones' => ['11.111.111/1111-11'],
    'all nines' => ['99999999999999'],
]);

it('throws when building from an invalid CNPJ', function () {
    Cnpj::fromString('11.222.333/0001-00');
})->throws(InvalidArgumentException::class, 'not a valid CNPJ');

it('formats and compares CNPJs', function () {
    $numeric = Cnpj::fromString('11222333000181');
    $alphanumeric = Cnpj::fromString('12abc34501de35');

    expect($numeric->formatted())->toBe('11.222.333/0001-81')
        ->and((string) $numeric)->toBe('11222333000181')
        ->and($numeric->isAlphanumeric())->toBeFalse()
        ->and($alphanumeric->formatted())->toBe('12.ABC.345/01DE-35')
        ->and($alphanumeric->isAlphanumeric())->toBeTrue()
        ->and($numeric->equals(Cnpj::fromString('11.222.333/0001-81')))->toBeTrue()
        ->and($numeric->equals($alphanumeric))->toBeFalse();
});

it('computes check digits for numeric and alphanumeric bases', function () {
    expect(Cnpj::checkDigits('112223330001'))->toBe('81')
        ->and(Cnpj::checkDigits('12ABC34501DE'))->toBe('35');
});

it('validates through the ValidCnpj rule', function (mixed $value, bool $passes) {
    $validator = Validator::make(['cnpj' => $value], ['cnpj' => [new ValidCnpj]]);

    expect($validator->passes())->toBe($passes);

    if (! $passes) {
        expect($validator->errors()->first('cnpj'))->toContain('não é válido');
    }
})->with([
    'valid' => ['11.222.333/0001-81', true],
    'invalid' => ['11.222.333/0001-82', false],
    'not a string' => [11222333000181, false],
]);
