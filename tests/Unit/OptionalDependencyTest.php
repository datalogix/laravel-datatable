<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Support\OptionalDependency;
use LogicException;
use stdClass;

test('it throws when the class is missing', function () {
    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('The [some/package] package is required to do something. Install it with: composer require some/package');

    OptionalDependency::require('This\\Class\\Does\\Not\\Exist', 'some/package', 'do something');
});

test('it does nothing when the class exists', function () {
    OptionalDependency::require(stdClass::class, 'some/package', 'do something');

    $this->addToAssertionCount(1);
});
