<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Support\OptionalDependency;
use LogicException;
use PHPUnit\Framework\TestCase;
use stdClass;

class OptionalDependencyTest extends TestCase
{
    public function test_it_throws_when_the_class_is_missing(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The [some/package] package is required to do something. Install it with: composer require some/package');

        OptionalDependency::require('This\\Class\\Does\\Not\\Exist', 'some/package', 'do something');
    }

    public function test_it_does_nothing_when_the_class_exists(): void
    {
        OptionalDependency::require(stdClass::class, 'some/package', 'do something');

        $this->addToAssertionCount(1);
    }
}
