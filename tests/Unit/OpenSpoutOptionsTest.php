<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Support\OpenSpoutOptions;
use OpenSpout\Reader\XLSX\Options as ReaderOptions;
use OpenSpout\Writer\XLSX\Options as WriterOptions;

test('read only options are given to the constructor as openspout 5 takes them', function () {
    $options = OpenSpoutOptions::make(ReadOnlyOptions::class, ['SHOULD_PRESERVE_EMPTY_ROWS' => true]);

    expect($options->SHOULD_PRESERVE_EMPTY_ROWS)->toBeTrue();
    expect($options->SHOULD_FORMAT_DATES)->toBeFalse();
});

test('writable options are set as properties as openspout 4 has them', function () {
    $options = OpenSpoutOptions::make(WritableOptions::class, ['SHOULD_PRESERVE_EMPTY_ROWS' => true]);

    expect($options->SHOULD_PRESERVE_EMPTY_ROWS)->toBeTrue();
    expect($options->SHOULD_FORMAT_DATES)->toBeFalse();
});

test('no values give the class defaults', function () {
    $options = OpenSpoutOptions::make(WritableOptions::class, []);

    expect($options->SHOULD_PRESERVE_EMPTY_ROWS)->toBeFalse();
    expect($options->SHOULD_FORMAT_DATES)->toBeFalse();
});

test('the installed openspout takes the options the package sets', function () {
    $writer = OpenSpoutOptions::make(WriterOptions::class, ['SHOULD_CREATE_NEW_SHEETS_AUTOMATICALLY' => false]);
    $reader = OpenSpoutOptions::make(ReaderOptions::class, ['SHOULD_PRESERVE_EMPTY_ROWS' => true]);

    expect($writer->SHOULD_CREATE_NEW_SHEETS_AUTOMATICALLY)->toBeFalse();
    expect($reader->SHOULD_PRESERVE_EMPTY_ROWS)->toBeTrue();
});

final readonly class ReadOnlyOptions
{
    public function __construct(
        public bool $SHOULD_FORMAT_DATES = false,
        public bool $SHOULD_PRESERVE_EMPTY_ROWS = false,
    ) {}
}

final class WritableOptions
{
    public bool $SHOULD_FORMAT_DATES = false;

    public bool $SHOULD_PRESERVE_EMPTY_ROWS = false;
}
