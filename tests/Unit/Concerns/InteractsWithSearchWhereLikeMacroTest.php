<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Builder;
use ReflectionProperty;

/**
 * This test registers a fake global "whereLike" macro on
 * Illuminate\Database\Eloquent\Builder to exercise the
 * LikeMode::whereLikeMacroAvailable() === true branch inside
 * InteractsWithSearch::applySearch() (the real macro is provided by the
 * optional "datalogix/laravel-builder-macros" package, which is not a
 * dependency of this project - see composer.json "suggest").
 *
 * Eloquent Builder's macro registry (static::$macros) is a global, static
 * array for the whole PHP process with no public "unregister" API, so the
 * registry is backed up in setUp() and restored in tearDown() via
 * reflection, keeping this from leaking into any other test file/class.
 */
class InteractsWithSearchWhereLikeMacroTest extends TestCase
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

    public function test_it_uses_the_where_like_macro_when_available(): void
    {
        Builder::macro('whereLike', function (string $column, string $value, bool $before = true, bool $after = true) {
            /** @var Builder $this */
            return $this->where($column, 'like', ($before ? '%' : '').$value.($after ? '%' : ''));
        });

        $builder = DataTableBuilder::make(key: 'search-macro')
            ->for(Post::class)
            ->searchUsing(['title']);

        $query = $builder->apply(DataTableState::fromArray(['search' => 'hello']));

        $this->assertStringContainsString('like', strtolower($query->toSql()));
        $this->assertContains('%hello%', $query->getBindings());
    }
}
