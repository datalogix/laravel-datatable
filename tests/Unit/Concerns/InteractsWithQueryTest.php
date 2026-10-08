<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Error;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use stdClass;

class InteractsWithQueryTest extends TestCase
{
    public function test_for_accepts_a_model_class_string(): void
    {
        $builder = DataTableBuilder::make(key: 'query-class-string')
            ->for(Post::class);

        $this->assertInstanceOf(Builder::class, $builder->query());
        $this->assertSame(Post::class, get_class($builder->query()->getModel()));
    }

    public function test_for_rejects_a_non_model_class_string(): void
    {
        $builder = DataTableBuilder::make(key: 'query-invalid-class-string');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('['.stdClass::class.'] must be an Eloquent model.');

        $builder->for(stdClass::class);
    }

    public function test_for_accepts_an_already_built_query_builder(): void
    {
        $source = (new Post)->newQuery()->where('title', 'Hello');

        $builder = DataTableBuilder::make(key: 'query-builder-instance')
            ->for($source);

        $this->assertStringContainsString('where "title" = ?', $builder->query()->toSql());
    }

    public function test_for_clones_the_given_query_builder_so_it_is_not_mutated(): void
    {
        $source = (new Post)->newQuery();

        $builder = DataTableBuilder::make(key: 'query-builder-clone')
            ->for($source);

        $builder->query()->where('title', 'Hello');

        $this->assertStringNotContainsString('where', $source->toSql());
    }

    public function test_query_returns_a_fresh_clone_on_every_call(): void
    {
        $builder = DataTableBuilder::make(key: 'query-fresh-clone')
            ->for(Post::class);

        $first = $builder->query();
        $first->where('title', 'Hello');

        $second = $builder->query();

        $this->assertStringNotContainsString('where', $second->toSql());
    }

    public function test_modify_query_using_is_applied_when_the_query_is_built(): void
    {
        $builder = DataTableBuilder::make(key: 'query-modifier')
            ->for(Post::class)
            ->modifyQueryUsing(fn (Builder $query) => $query->where('title', 'Hello'));

        $this->assertStringContainsString('where "title" = ?', $builder->query()->toSql());
    }

    public function test_modify_query_using_is_applied_through_apply(): void
    {
        $builder = DataTableBuilder::make(key: 'query-modifier-apply')
            ->for(Post::class)
            ->modifyQueryUsing(fn (Builder $query) => $query->where('title', 'Hello'));

        $query = $builder->apply(DataTableState::fromArray([]));

        $this->assertStringContainsString('where "title" = ?', $query->toSql());
    }

    public function test_calling_query_before_for_was_ever_called_fails(): void
    {
        $builder = DataTableBuilder::make(key: 'query-before-for');

        $this->expectException(Error::class);

        $builder->query();
    }
}
