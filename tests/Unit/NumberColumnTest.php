<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\NumberColumn;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Number;
use TALLKit\TALLKit;

enum NumberColumnTestPriority: int
{
    case High = 3;
}

uses(TestCase::class);

test('build renders an empty string for a blank value', function () {
    $column = NumberColumn::make('amount');

    expect($column->build(['amount' => null]))->toBe('');
    expect($column->build(['amount' => '']))->toBe('');
});

test('build formats a plain number by default', function () {
    $column = NumberColumn::make('amount');

    expect($column->build(['amount' => 1234.5]))->toBe('1,234.5');
});

test('decimals controls the number of decimal places', function () {
    $column = NumberColumn::make('amount')->decimals(2);

    expect($column->build(['amount' => 1234.5]))->toBe('1,234.50');
});

test('currency formats the value as currency', function () {
    $column = NumberColumn::make('amount')->currency('EUR')->decimals(2);

    expect($column->build(['amount' => 1234.5]))->toBe('€1,234.50');
});

test('currency defaults to usd when called without arguments', function () {
    $column = NumberColumn::make('amount')->currency();

    expect($column->build(['amount' => 1234]))->toBe('$1,234.00');
});

test('prefix and suffix wrap the formatted number', function () {
    $column = NumberColumn::make('amount')->prefix('~')->suffix(' items');

    expect($column->build(['amount' => 5]))->toBe('~5 items');
});

test('build html escapes the final string', function () {
    $column = NumberColumn::make('amount')->prefix('<b>')->suffix('</b>');

    expect($column->build(['amount' => 5]))->toBe('&lt;b&gt;5&lt;/b&gt;');
});

test('without intl a number keeps up to three decimals of its own', function () {
    withoutIntl(function () {
        $column = NumberColumn::make('amount');

        expect($column->build(['amount' => 1234]))->toBe('1,234');
        expect($column->build(['amount' => 1234.5]))->toBe('1,234.5');
        expect($column->build(['amount' => 0.12549]))->toBe('0.125');
        expect($column->build(['amount' => -1234.25]))->toBe('-1,234.25');
    });
});

test('a tiny negative number shows as zero without a sign', function () {
    config(['tallkit.number' => ['decimal_separator' => ',', 'thousands_separator' => '.']]);

    expect(NumberColumn::make('amount')->build(['amount' => -0.0004]))->toBe('0');
    expect(NumberColumn::make('amount')->decimals(2)->build(['amount' => -0.001]))->toBe('0,00');

    withoutIntl(function () {
        expect(NumberColumn::make('amount')->build(['amount' => -0.0004]))->toBe('0');
        expect(NumberColumn::make('amount')->decimals(2)->build(['amount' => -0.001]))->toBe('0,00');
    });
});

test('a number longer than a float holds shows every digit', function () {
    config(['tallkit.number' => ['decimal_separator' => ',', 'thousands_separator' => '.']]);

    expect(NumberColumn::make('id')->build(['id' => '12345678901234567890']))->toBe('12.345.678.901.234.567.890');
    expect(NumberColumn::make('n')->build(['n' => '-1234567890123456.7890']))->toBe('-1.234.567.890.123.456,789');
    expect(NumberColumn::make('n')->decimals(2)->build(['n' => '1234567890123456.789']))->toBe('1.234.567.890.123.456,79');

    withoutIntl(function () {
        expect(NumberColumn::make('id')->build(['id' => '12345678901234567890']))->toBe('12.345.678.901.234.567.890');
    });
});

test('without intl decimals still applies', function () {
    withoutIntl(function () {
        expect(NumberColumn::make('amount')->decimals(2)->build(['amount' => 1234.5]))->toBe('1,234.50');
    });
});

test('without intl a currency is shown by its code with two decimals', function () {
    withoutIntl(function () {
        expect(NumberColumn::make('amount')->currency('BRL')->build(['amount' => 1234.5]))->toBe('BRL 1,234.50');
        expect(NumberColumn::make('amount')->currency('BRL')->decimals(0)->build(['amount' => 1234.5]))->toBe('BRL 1,235');
    });
});

test('without intl the separators come from the config', function () {
    config(['tallkit.number' => ['decimal_separator' => ',', 'thousands_separator' => '.']]);

    withoutIntl(function () {
        $column = NumberColumn::make('amount')->prefix('~')->suffix(' un');

        expect($column->build(['amount' => 1234.5]))->toBe('~1.234,5 un');
        expect(NumberColumn::make('amount')->currency('BRL')->build(['amount' => 1234.5]))->toBe('BRL 1.234,50');
    });
});

/**
 * Runs $callback as without the intl extension: tallkit, which formats the numbers, says it isn't loaded.
 */
function withoutIntl(\Closure $callback): void
{
    $tallkit = app(TALLKit::class);
    app()->instance(TALLKit::class, \Mockery::mock(TALLKit::class)->makePartial()->shouldReceive('hasIntl')->andReturn(false)->getMock());

    try {
        $callback();
    } finally {
        app()->instance(TALLKit::class, $tallkit);
    }
}

test('a number follows the app locale like a date does', function () {
    app()->setLocale('pt_BR');

    expect(NumberColumn::make('amount')->build(['amount' => 1234.5]))->toBe('1.234,5');
    expect(NumberColumn::make('amount')->currency('BRL')->build(['amount' => 1234.5]))->toBe(e(Number::currency(1234.5, 'BRL', 'pt_BR')));
});

test('configured separators win over the locale with intl too', function () {
    config(['tallkit.number' => ['decimal_separator' => ',', 'thousands_separator' => ' ']]);

    expect(NumberColumn::make('amount')->decimals(2)->build(['amount' => 1234.5]))->toBe('1 234,50');
    $this->assertStringContainsString('1 234,50', html_entity_decode(NumberColumn::make('amount')->currency('USD')->build(['amount' => 1234.5])));
});

/**
 * @return array<string, array{0: string, 1: string|int|float}>
 */
dataset('exportedNumbers', fn () => [
    'a negative decimal' => ['-12.50', -12.5],
    'an integer' => ['42', 42],
    'a negative integer' => ['-42', -42],
    'an integer with a plus sign' => ['+5', 5],
    'an integer written with zero decimals' => ['42.00', 42],
    'a fraction' => ['0.5', 0.5],
    'a fraction with one significant digit after zeros' => ['0.0000000000000001', 1.0E-16],
    // A leading zero makes it a code (a zip code, "007"), kept as written.
    'a code with a leading zero' => ['007', '007'],
    'a zip code' => ['01310', '01310'],
    'fifteen digits' => ['123456789012345', 123456789012345],
    'sixteen digits' => ['1234567890123456', '1234567890123456'],
    'eighteen digits' => ['123456789012345678', '123456789012345678'],
    'more digits than a float holds' => ['12345678901234567.89', '12345678901234567.89'],
    'seventeen significant digits' => ['99999999999999.999', '99999999999999.999'],
    'twenty-one digits' => ['123456789012345678901', '123456789012345678901'],
    'an exponent' => ['1e999', '1e999'],
    'text' => ['N/A', 'N/A'],
]);

test('export turns a number string into a number only when nothing is lost', function (string $value, string|int|float $expected) {
    expect(NumberColumn::make('total')->exportValue(['total' => $value]))->toBe($expected);
})->with('exportedNumbers');

test('export leaves an exporter result alone', function () {
    $column = NumberColumn::make('total')->exportUsing(fn ($value) => '10.00');

    expect($column->exportValue(['total' => 3]))->toBe('10.00');
});

test('text from format using or a value that is no number is shown as it is', function () {
    expect(NumberColumn::make('total')->formatUsing(fn ($value) => 'R$ '.$value)->build(['total' => 10]))->toBe('R$ 10');
    expect(NumberColumn::make('total')->build(['total' => 'N/A']))->toBe('N/A');
    expect(NumberColumn::make('total')->build(['total' => '<b>']))->toBe('&lt;b&gt;');
});

test('a number rounds half up with intl and without it', function () {
    $assertHalfUp = function (): void {
        expect(NumberColumn::make('n')->decimals(0)->build(['n' => 2.5]))->toBe('3');
        expect(NumberColumn::make('n')->decimals(1)->build(['n' => 0.25]))->toBe('0.3');
    };

    $assertHalfUp();
    withoutIntl($assertHalfUp);
});

test('a number longer than a float holds rounds half up and carries', function () {
    config(['tallkit.number' => ['decimal_separator' => ',', 'thousands_separator' => '.']]);

    expect(NumberColumn::make('n')->decimals(2)->build(['n' => '9999999999999999.995']))->toBe('10.000.000.000.000.000,00');
    expect(NumberColumn::make('n')->decimals(0)->build(['n' => '1234567890123456.5']))->toBe('1.234.567.890.123.457');
    expect(NumberColumn::make('n')->decimals(2)->build(['n' => '1234567890123456.404']))->toBe('1.234.567.890.123.456,40');
});

test('a currency longer than a float holds is shown like a short one', function () {
    app()->setLocale('pt_BR');

    $column = NumberColumn::make('amount')->currency('BRL');

    expect($column->build(['amount' => '12.50']))->toBe(e(Number::currency(12.5, 'BRL', 'pt_BR')));
    expect($column->build(['amount' => '1234567890123456.50']))->toBe(e('R$'."\u{A0}".'1.234.567.890.123.456,50'));
    expect($column->build(['amount' => '-1234567890123456.505']))->toBe(e('-R$'."\u{A0}".'1.234.567.890.123.456,51'));

    withoutIntl(function () use ($column) {
        expect($column->build(['amount' => '1234567890123456.5']))->toBe('BRL 1,234,567,890,123,456.50');
    });
});

test('a long number below one keeps its zero', function () {
    config(['tallkit.number' => ['decimal_separator' => ',', 'thousands_separator' => '.']]);

    expect(NumberColumn::make('n')->build(['n' => '0.1234567890123456789']))->toBe('0,1234567890123456789');
});

test('a long negative number that rounds to zero shows no sign', function () {
    config(['tallkit.number' => ['decimal_separator' => ',', 'thousands_separator' => '.']]);

    expect(NumberColumn::make('n')->decimals(2)->build(['n' => '-0.001234567890123456789']))->toBe('0,00');
});

test('a currency below one half keeps its cents', function () {
    expect(NumberColumn::make('amount')->currency('USD')->build(['amount' => 0.4]))->toBe('$0.40');
});

test('decimals below zero count as none', function () {
    expect(NumberColumn::make('n')->decimals(-1)->build(['n' => 12.5]))->toBe('13');
});

test('an int backed enum is shown as its number', function () {
    expect(NumberColumn::make('priority')->build(['priority' => NumberColumnTestPriority::High]))->toBe('3');
});
