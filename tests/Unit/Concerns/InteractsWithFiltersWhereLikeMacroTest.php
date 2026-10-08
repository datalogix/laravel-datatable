<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\InputFilter;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Builder;
use ReflectionProperty;

/**
 * Registers a fake global "whereLike" macro on
 * Illuminate\Database\Eloquent\Builder to exercise the
 * LikeMode::whereLikeMacroAvailable() === true branch inside
 * Filter::apply() (the real macro ships in the optional
 * "datalogix/laravel-builder-macros" package, not a dependency here).
 *
 * Eloquent Builder's macro registry is global/static for the whole PHP
 * process with no public "unregister" API, so the registry is backed up
 * in setUp() and restored in tearDown() via reflection, keeping this from
 * leaking into any other test file/class.
 */
class InteractsWithFiltersWhereLikeMacroTest extends TestCase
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

    public function test_a_like_filter_uses_the_where_like_macro_when_available(): void
    {
        Builder::macro('whereLike', function (string $column, string $value, bool $before = true, bool $after = true) {
            /** @var Builder $this */
            return $this->where($column, 'like', ($before ? '%' : '').$value.($after ? '%' : ''));
        });

        Post::create(['title' => 'Hello world']);
        Post::create(['title' => 'Something else']);

        $builder = DataTableBuilder::make(key: 'filters-macro')
            ->for(Post::class)
            ->filter(InputFilter::make(name: 'title')->like());

        $rows = $builder->apply(DataTableState::fromArray(['filters' => ['title' => 'hello']]))->get();

        $this->assertCount(1, $rows);
        $this->assertSame('Hello world', $rows->first()->title);
    }
}
