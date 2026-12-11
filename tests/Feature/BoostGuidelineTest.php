<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Facades\Blade;

uses(TestCase::class);

// Laravel Boost renders the guide through Blade: a tag written as text outside @verbatim (`<x-slot:empty>`, even in
// Markdown backticks) would be compiled into a real slot or component and break it.
test('the boost guide renders as its own text', function () {
    $source = file_get_contents(__DIR__.'/../../resources/boost/guidelines/core.blade.php');

    expect(Blade::compileString($source))->not->toContain('<?php')
        ->and(trim(Blade::render($source)))->toBe(trim(str_replace(['@verbatim', '@endverbatim'], '', $source)));
});
