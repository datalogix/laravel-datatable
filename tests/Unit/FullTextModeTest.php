<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Filters\FullTextMode;

test('options name the mode for where full text', function (FullTextMode $mode, array $expected) {
    expect($mode->options())->toBe($expected);
})->with('modes');

dataset('modes', fn () => [
    'natural' => [FullTextMode::Natural, ['mode' => 'natural']],
    'boolean' => [FullTextMode::Boolean, ['mode' => 'boolean']],
    'natural with expansion' => [FullTextMode::NaturalWithExpansion, ['mode' => 'natural', 'expanded' => true]],
]);
