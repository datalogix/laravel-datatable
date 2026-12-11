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

uses(TestCase::class);

test('for accepts a model class string', function () {
    $builder = DataTableBuilder::make(key: 'query-class-string')
        ->for(Post::class);

    expect($builder->getQuery())->toBeInstanceOf(Builder::class);
    expect($builder->getQuery()->getModel()::class)->toBe(Post::class);
});

test('for rejects a non model class string', function () {
    $builder = DataTableBuilder::make(key: 'query-invalid-class-string');

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('['.stdClass::class.'] must be an Eloquent model.');

    $builder->for(stdClass::class);
});

test('for accepts an already built query builder', function () {
    $source = (new Post)->newQuery()->where('title', 'Hello');

    $builder = DataTableBuilder::make(key: 'query-builder-instance')
        ->for($source);

    $this->assertStringContainsString('where "title" = ?', $builder->getQuery()->toSql());
});

test('a query changed after it was handed to for does not change the table', function () {
    $source = (new Post)->newQuery();

    $builder = DataTableBuilder::make(key: 'query-builder-handed-over')
        ->for($source);

    $source->where('title', 'Hello');

    $this->assertStringNotContainsString('where', $builder->getQuery()->toSql());
});

test('query returns a fresh clone on every call', function () {
    $builder = DataTableBuilder::make(key: 'query-fresh-clone')
        ->for(Post::class);

    $first = $builder->getQuery();
    $first->where('title', 'Hello');

    $second = $builder->getQuery();

    $this->assertStringNotContainsString('where', $second->toSql());
});

test('modify query using is applied through apply', function () {
    $builder = DataTableBuilder::make(key: 'query-modifier-apply')
        ->for(Post::class)
        ->modifyQueryUsing(fn (Builder $query) => $query->where('title', 'Hello'));

    $query = $builder->apply(DataTableState::fromArray([]));

    $this->assertStringContainsString('where "title" = ?', $query->toSql());
});

test('calling query before for was ever called fails', function () {
    $builder = DataTableBuilder::make(key: 'query-before-for');

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('The data table [query-before-for] has no query: call ->for(Post::class) or ->for(Post::query()) on it.');

    $builder->getQuery();
});

test('a search on a base query with or where stays inside of it', function () {
    $builder = orWhereTable();

    expect($builder->apply(DataTableState::fromArray(['search' => 'public']))->pluck('title')->all())->toBe(['public']);
    expect($builder->apply(DataTableState::fromArray(['search' => 'other']))->pluck('title')->all())->toBe([]);
});

test('a base query with or where lists only its own rows', function () {
    $builder = orWhereTable();

    expect($builder->apply(DataTableState::fromArray([]))->count())->toBe(3);
    expect($builder->matchingRecords(DataTableState::fromArray([]))->pluck('title')->all())->toBe(['mine-a', 'mine-b', 'public']);
});

test('a key outside of a base query with or where finds nothing', function () {
    $builder = orWhereTable();

    // The fourth post is outside of the table's rows: a key forged by the client.
    expect($builder->resolveRecord(4))->toBeNull();
    expect($builder->resolveSelectedRecords([4])->all())->toBe([]);
    expect($builder->hasSelectedRecords([4]))->toBeFalse();
    expect($builder->resolveRecord(3)?->title)->toBe('public');
});

function orWhereTable(): DataTableBuilder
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

test('an or where added by modify query using is grouped too', function () {
    Post::create(['title' => 'mine', 'slug' => 'mine']);
    $other = Post::create(['title' => 'other']);

    $builder = DataTableBuilder::make(key: 'query-modifier-or-where')
        ->for(Post::query()->where('is_admin', false))
        ->modifyQueryUsing(fn (Builder $query) => $query->where('slug', 'mine')->orWhere('slug', 'pub'))
        ->column(TextColumn::make('title')->searchable());

    expect($builder->resolveRecord($other->id))->toBeNull();
    expect($builder->apply(DataTableState::fromArray(['search' => 'other']))->pluck('title')->all())->toBe([]);
});

test('grouped or wheres keep their bindings and global scopes still apply', function () {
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

    $query = $builder->getQuery()->whereKey(2);

    expect($query->toSql())->toBe('select "posts".* from "posts" inner join "posts" as "parents" on "parents"."id" = "posts"."id" where ("posts"."slug" = ? or "posts"."slug" = ?) and "posts"."id" = ? and "posts"."is_admin" = ?');
    expect($query->getBindings())->toBe(['mine', 'pub', 2, false]);
    expect($query->first())->toBeNull();
    expect($builder->getQuery()->pluck('title')->all())->toBe(['mine']);
});

test('a query without or where is left as it is', function () {
    $builder = DataTableBuilder::make(key: 'query-and-where')
        ->for(Post::query()->where('slug', 'mine')->where('title', 'a'));

    $this->assertStringContainsString('where "slug" = ? and "title" = ?', $builder->getQuery()->toSql());
});
