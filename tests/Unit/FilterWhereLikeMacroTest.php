<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\InputFilter;
use Datalogix\DataTable\Filters\LikeMode;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Builder;
use ReflectionProperty;

/**
 * `Builder::macro()` registers a GLOBAL macro shared by every Eloquent\Builder
 * instance in the process, so registering `whereLike` here would otherwise leak
 * into every other test in the suite (this package doesn't depend on
 * datalogix/laravel-builder-macros, so `whereLike` never exists in normal test
 * runs). This class is kept isolated and restores the original macro registry
 * in tearDown() via reflection on Macroable's protected static $macros array,
 * so no other test file ever observes the macro.
 */
class FilterWhereLikeMacroTest extends TestCase
{
    protected array $originalMacros = [];

    protected function setUp(): void
    {
        parent::setUp();

        $property = new ReflectionProperty(Builder::class, 'macros');
        $this->originalMacros = $property->getValue();
    }

    protected function tearDown(): void
    {
        $property = new ReflectionProperty(Builder::class, 'macros');
        $property->setValue(null, $this->originalMacros);

        parent::tearDown();
    }

    public function test_apply_calls_the_where_like_macro_when_it_is_registered(): void
    {
        $calls = [];

        Builder::macro('whereLike', function ($column, $value, $start = true, $end = true) use (&$calls) {
            $calls[] = [$column, $value, $start, $end];

            return $this;
        });

        $this->assertTrue(Builder::hasGlobalMacro('whereLike'));

        $filter = InputFilter::make('title')->like(LikeMode::Any);
        $state = DataTableState::fromArray(['filters' => ['title' => 'fo%o_bar']]);

        $query = Post::query();
        $filter->apply($query, $state);

        $this->assertCount(1, $calls);
        $this->assertSame('title', $calls[0][0]);
        $this->assertSame(LikeMode::escape('fo%o_bar'), $calls[0][1]);
        $this->assertTrue($calls[0][2]);
        $this->assertTrue($calls[0][3]);
    }

    public function test_apply_passes_the_correct_wildcards_for_starts_with_when_the_macro_is_registered(): void
    {
        $calls = [];

        Builder::macro('whereLike', function ($column, $value, $start = true, $end = true) use (&$calls) {
            $calls[] = [$column, $value, $start, $end];

            return $this;
        });

        $filter = InputFilter::make('title')->like(LikeMode::StartsWith);
        $state = DataTableState::fromArray(['filters' => ['title' => 'foo']]);

        $query = Post::query();
        $filter->apply($query, $state);

        $this->assertCount(1, $calls);
        [$start, $end] = LikeMode::StartsWith->wildcards();
        $this->assertSame($start, $calls[0][2]);
        $this->assertSame($end, $calls[0][3]);
    }
}
