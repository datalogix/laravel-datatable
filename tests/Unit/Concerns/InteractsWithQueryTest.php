<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use LogicException;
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

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The data table [query-before-for] has no query: call ->for(Post::class) or ->for(Post::query()) on it.');

        $builder->query();
    }

    public function test_a_search_on_a_base_query_with_or_where_stays_inside_of_it(): void
    {
        $builder = $this->orWhereTable();

        $this->assertSame(['public'], $builder->apply(DataTableState::fromArray(['search' => 'public']))->pluck('title')->all());
        $this->assertSame([], $builder->apply(DataTableState::fromArray(['search' => 'other']))->pluck('title')->all());
    }

    public function test_a_base_query_with_or_where_lists_only_its_own_rows(): void
    {
        $builder = $this->orWhereTable();

        $this->assertSame(3, $builder->apply(DataTableState::fromArray([]))->count());
        $this->assertSame(['mine-a', 'mine-b', 'public'], $builder->matchingRecords(DataTableState::fromArray([]))->pluck('title')->all());
    }

    public function test_a_key_outside_of_a_base_query_with_or_where_finds_nothing(): void
    {
        $builder = $this->orWhereTable();

        // The fourth post is outside of the table's rows: a key forged by the client.
        $this->assertNull($builder->resolveRecord(4));
        $this->assertSame([], $builder->resolveSelectedRecords([4])->all());
        $this->assertFalse($builder->hasSelectedRecords([4]));
        $this->assertSame('public', $builder->resolveRecord(3)?->title);
    }

    protected function orWhereTable(): DataTableBuilder
    {
        Post::create(['title' => 'mine-a', 'slug' => 'mine']);
        Post::create(['title' => 'mine-b', 'slug' => 'mine']);
        Post::create(['title' => 'public', 'slug' => 'pub']);
        Post::create(['title' => 'other']);

        return DataTableBuilder::make(key: 'query-or-where')
            ->for(Post::query()->where('slug', 'mine')->orWhere('slug', 'pub'))
            ->column(TextColumn::make('title')->searchable())
            ->bulkAction(BulkAction::make('noop')->handleUsing(fn () => null));
    }

    public function test_an_or_where_added_by_modify_query_using_is_grouped_too(): void
    {
        Post::create(['title' => 'mine', 'slug' => 'mine']);
        $other = Post::create(['title' => 'other']);

        $builder = DataTableBuilder::make(key: 'query-modifier-or-where')
            ->for(Post::query()->where('is_admin', false))
            ->modifyQueryUsing(fn (Builder $query) => $query->where('slug', 'mine')->orWhere('slug', 'pub'))
            ->column(TextColumn::make('title')->searchable());

        $this->assertNull($builder->resolveRecord($other->id));
        $this->assertSame([], $builder->apply(DataTableState::fromArray(['search' => 'other']))->pluck('title')->all());
    }

    public function test_grouped_or_wheres_keep_their_bindings_and_global_scopes_still_apply(): void
    {
        $model = new class extends Post
        {
            protected $table = 'posts';

            protected static function booted(): void
            {
                self::addGlobalScope('not-admin', fn (Builder $query) => $query->where('posts.is_admin', false));
            }
        };

        Post::create(['title' => 'mine', 'slug' => 'mine']);
        Post::forceCreate(['title' => 'admin', 'slug' => 'pub', 'is_admin' => true]);

        $builder = DataTableBuilder::make(key: 'query-or-where-scoped')
            ->for($model->newQuery()->join('posts as parents', 'parents.id', '=', 'posts.id')->select('posts.*')->where('posts.slug', 'mine')->orWhere('posts.slug', 'pub'));

        $query = $builder->query()->whereKey(2);

        $this->assertSame(
            'select "posts".* from "posts" inner join "posts" as "parents" on "parents"."id" = "posts"."id" where ("posts"."slug" = ? or "posts"."slug" = ?) and "posts"."id" = ? and "posts"."is_admin" = ?',
            $query->toSql(),
        );
        $this->assertSame(['mine', 'pub', 2, false], $query->getBindings());
        $this->assertNull($query->first());
        $this->assertSame(['mine'], $builder->query()->pluck('title')->all());
    }

    public function test_a_query_without_or_where_is_left_as_it_is(): void
    {
        $builder = DataTableBuilder::make(key: 'query-and-where')
            ->for(Post::query()->where('slug', 'mine')->where('title', 'a'));

        $this->assertStringContainsString('where "slug" = ? and "title" = ?', $builder->query()->toSql());
    }
}
