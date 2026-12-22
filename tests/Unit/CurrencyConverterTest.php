<?php

use App\Support\CurrencyConverter;

it('keeps the amount when currencies match', function () {
    expect(CurrencyConverter::convert(9500, 'LKR', 'LKR', 300))->toBe([
        'amount' => 9500.0,
        'fx_rate' => 1.0,
    ]);
});

it('converts USD to LKR with the organization rate', function () {
    expect(CurrencyConverter::convert(15, 'USD', 'LKR', 300))->toBe([
        'amount' => 4500.0,
        'fx_rate' => 300.0,
    ]);
});

it('requires a USD to LKR rate when currencies differ', function () {
    CurrencyConverter::convert(15, 'USD', 'LKR', null);
})->throws(InvalidArgumentException::class);
