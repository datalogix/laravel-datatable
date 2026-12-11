<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Filters\LikeMode;

test('pattern escapes special like characters in the value first', function () {
    expect(LikeMode::Any->pattern('50%_off\\'))->toBe('%50\%\_off\\\\%');
});

test('escape leaves ordinary characters untouched', function () {
    expect(LikeMode::escape('hello world'))->toBe('hello world');
});
