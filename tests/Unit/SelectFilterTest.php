<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Filters\SelectFilter;
use PHPUnit\Framework\TestCase;

/**
 * SelectFilter's apply()/render() behavior for array values is already covered
 * end-to-end by tests/Feature/FilterMultiSelectTest.php. This file only covers
 * the options()/getOptions() accessor pair that SelectFilter adds on top of the
 * abstract Filter, which isn't exercised anywhere else.
 */
class SelectFilterTest extends TestCase
{
    public function test_options_defaults_to_an_empty_array(): void
    {
        $filter = SelectFilter::make('status');

        $this->assertSame([], $filter->getOptions());
    }

    public function test_options_sets_and_getoptions_returns_the_configured_options(): void
    {
        $filter = SelectFilter::make('status')->options(['open' => 'Open', 'closed' => 'Closed']);

        $this->assertSame(['open' => 'Open', 'closed' => 'Closed'], $filter->getOptions());
    }

    public function test_options_can_be_reassigned(): void
    {
        $filter = SelectFilter::make('status')->options(['a' => 'A']);
        $filter->options(['b' => 'B']);

        $this->assertSame(['b' => 'B'], $filter->getOptions());
    }
}
