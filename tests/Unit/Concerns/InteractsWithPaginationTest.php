<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;

uses(TestCase::class);

test('per page is clamped to a minimum of one', function () {
    $builder = DataTableBuilder::make(key: 'pagination-per-page-clamp')
        ->for(Post::class)
        ->perPage(0);

    expect($builder->getPerPage())->toBe(1);

    $builder->perPage(-5);

    expect($builder->getPerPage())->toBe(1);
});

test('the per page options default comes from config', function () {
    config(['datatable.per_page_options' => [10, 25]]);

    expect(DataTableBuilder::make(key: 'pagination-options-config')->getPerPageOptions())->toBe([10, 15, 25]);
});

test('per page options are clamped and normalized', function () {
    $builder = DataTableBuilder::make(key: 'pagination-options-clamp')
        ->for(Post::class)
        ->perPageOptions([0, -1, '10', 20]);

    // Only whole numbers of at least 1, each once, smallest first, with the default page size (15) among them.
    expect($builder->getPerPageOptions())->toBe([10, 15, 20]);
});

test('per page options are deduplicated sorted and include the default', function () {
    $builder = DataTableBuilder::make(key: 'pagination-options-sorted')
        ->for(Post::class)
        ->perPage(25)
        ->perPageOptions([50, 10, 50]);

    expect($builder->getPerPageOptions())->toBe([10, 25, 50]);
});

test('empty per page options offer no page sizes', function () {
    expect(DataTableBuilder::make(key: 'pagination-options-none')->perPageOptions([])->getPerPageOptions())->toBe([]);
});

test('null per page options offer no page sizes', function () {
    expect(DataTableBuilder::make(key: 'pagination-options-null')->perPageOptions(null)->getPerPageOptions())->toBe([]);
});

test('has per page options is false with only one option', function () {
    $builder = DataTableBuilder::make(key: 'pagination-single-option')
        ->for(Post::class)
        ->perPageOptions([15]);

    expect($builder->hasPerPageOptions())->toBeFalse();
});

test('has per page options is true with more than one option', function () {
    $builder = DataTableBuilder::make(key: 'pagination-multiple-options')
        ->for(Post::class)
        ->perPageOptions([15, 30]);

    expect($builder->hasPerPageOptions())->toBeTrue();
});

test('has per page options is false when pagination is disabled', function () {
    $builder = DataTableBuilder::make(key: 'pagination-disabled-options')
        ->for(Post::class)
        ->perPageOptions([15, 30])
        ->paginated(false);

    expect($builder->hasPerPageOptions())->toBeFalse();
});

test('an unpaginated table returns a plain collection instead of a paginator', function () {
    Post::create(['title' => 'First']);
    Post::create(['title' => 'Second']);

    $builder = DataTableBuilder::make(key: 'pagination-without')
        ->for(Post::class)
        ->paginated(false);

    $rows = $builder->paginate(DataTableState::fromArray([]));

    expect($rows)->toBeInstanceOf(EloquentCollection::class);
    $this->assertNotInstanceOf(LengthAwarePaginator::class, $rows);
    expect($rows)->toHaveCount(2);
});

test('paginated turns pagination back on after paginated false', function () {
    $builder = DataTableBuilder::make(key: 'pagination-with-pagination')
        ->for(Post::class)
        ->paginated(false)
        ->paginated();

    expect($builder->isPaginated())->toBeTrue();

    $rows = $builder->paginate(DataTableState::fromArray([]));

    expect($rows)->toBeInstanceOf(LengthAwarePaginator::class);
});

test('allowed per page takes an offered page size and falls back to the default otherwise', function (array $options, int $requested, int $expected) {
    $builder = DataTableBuilder::make(key: 'pagination-allowed-per-page')
        ->for(Post::class)
        ->perPage(15)
        ->perPageOptions($options);

    $rows = $builder->paginate(DataTableState::fromArray(['perPage' => $requested]));

    expect($rows->perPage())->toBe($expected);
})->with('requestedPerPages');

dataset('requestedPerPages', fn () => [
    'the default' => [[5, 15, 30], 15, 15],
    'an offered size' => [[5, 15, 30], 30, 30],
    'a size not offered' => [[5, 15, 30], 999, 15],
    'no options at all' => [[], 999, 15],
]);

test('a page whose offset does not fit in an integer is clamped to the last page, not wrapped to the first', function () {
    foreach (range(1, 7) as $i) {
        Post::create(['title' => "Post {$i}"]);
    }

    $builder = DataTableBuilder::make(key: 'pagination-huge-page')
        ->for(Post::class)
        ->perPage(5);

    $rows = $builder->paginate(DataTableState::fromArray(['page' => PHP_INT_MAX, 'perPage' => 5]));

    expect($rows->currentPage())->toBe(2)
        ->and($rows->total())->toBe(7)
        ->and(collect($rows->items())->pluck('title')->all())->toBe(['Post 6', 'Post 7']);
});

test('paginate defaults to page one when there are no records', function () {
    $builder = DataTableBuilder::make(key: 'pagination-no-records')
        ->for(Post::class);

    $rows = $builder->paginate(DataTableState::fromArray(['page' => 999]));

    expect($rows->currentPage())->toBe(1);
    expect($rows)->toHaveCount(0);
});

/**
 * The SQL $callback runs, and what it returns.
 *
 * @return array{0: mixed, 1: list<string>}
 */
function paginationQueries(\Closure $callback): array
{
    $sql = [];
    DB::listen(function ($query) use (&$sql) {
        $sql[] = strtolower($query->sql);
    });

    return [$callback(), $sql];
}

test('a first page that is not full is the last one, counted without a count query', function () {
    $this->createPosts(3);
    $builder = DataTableBuilder::make(name: 'posts')->for(Post::class)->perPage(5);

    [$rows, $sql] = paginationQueries(fn () => $builder->paginate(DataTableState::fromArray(['perPage' => 5])));

    expect($rows->total())->toBe(3)
        ->and($rows->items())->toHaveCount(3)
        ->and($sql)->toHaveCount(1)
        ->and($sql[0])->not->toContain('count(');
});

test('an empty table is one empty page, without a count query', function () {
    $builder = DataTableBuilder::make(name: 'posts')->for(Post::class)->perPage(5);

    [$rows, $sql] = paginationQueries(fn () => $builder->paginate(DataTableState::fromArray(['perPage' => 5])));

    expect([$rows->total(), $rows->currentPage(), $rows->lastPage()])->toBe([0, 1, 1])
        ->and($sql)->toHaveCount(1);
});

test('a later page that is not full counts the rows before it', function () {
    $this->createPosts(7);
    $builder = DataTableBuilder::make(name: 'posts')->for(Post::class)->perPage(5);

    [$rows, $sql] = paginationQueries(fn () => $builder->paginate(DataTableState::fromArray(['page' => 2, 'perPage' => 5])));

    expect([$rows->total(), $rows->currentPage(), $rows->lastPage()])->toBe([7, 2, 2])
        ->and(array_map(fn ($post) => $post->title, $rows->items()))->toBe(['Post 6', 'Post 7'])
        ->and($sql)->toHaveCount(1);
});

test('a full page is counted once, and its rows are not read again', function () {
    $this->createPosts(10);
    $builder = DataTableBuilder::make(name: 'posts')->for(Post::class)->perPage(5);

    [$rows, $sql] = paginationQueries(fn () => $builder->paginate(DataTableState::fromArray(['perPage' => 5])));

    expect([$rows->total(), $rows->currentPage(), $rows->lastPage()])->toBe([10, 1, 2])
        ->and($sql)->toHaveCount(2)
        ->and($sql[1])->toContain('count(');
});

test('a page past the last one reads the last page once it is counted', function () {
    $this->createPosts(6);
    $builder = DataTableBuilder::make(name: 'posts')->for(Post::class)->perPage(5);

    [$rows, $sql] = paginationQueries(fn () => $builder->paginate(DataTableState::fromArray(['page' => 4, 'perPage' => 5])));

    expect([$rows->total(), $rows->currentPage()])->toBe([6, 2])
        ->and(array_map(fn ($post) => $post->title, $rows->items()))->toBe(['Post 6'])
        ->and($sql)->toHaveCount(3);
});

test('the paginator keeps the page name and links of the table', function () {
    $this->createPosts(10);
    $builder = DataTableBuilder::make(name: 'posts')->for(Post::class)->perPage(5);

    $rows = $builder->paginate(DataTableState::fromArray(['pageName' => 'postsPage', 'perPage' => 5]));

    expect($rows->getPageName())->toBe('postsPage')
        ->and($rows->nextPageUrl())->toContain('postsPage=2');
});

test('a simple pagination pages without counting the rows', function () {
    $this->createPosts(5);
    $builder = DataTableBuilder::make(key: 'pagination-simple')->for(Post::class)->perPage(2)->simplePagination();

    DB::enableQueryLog();
    $first = $builder->paginate(DataTableState::fromArray(['page' => 1, 'perPage' => 2]));
    $last = $builder->paginate(DataTableState::fromArray(['page' => 3, 'perPage' => 2]));
    $queries = array_column(DB::getQueryLog(), 'query');

    expect($builder->hasSimplePagination())->toBeTrue()
        ->and($first)->toBeInstanceOf(Paginator::class)
        ->and([$first->pluck('id')->all(), $first->hasMorePages()])->toBe([[1, 2], true])
        ->and([$last->pluck('id')->all(), $last->hasMorePages()])->toBe([[5], false])
        ->and($queries)->toHaveCount(2)
        ->and(implode(' ', $queries))->not->toContain('count(');
});

test('a simple pagination has no next page after a last one that is full', function () {
    $this->createPosts(4);

    $rows = DataTableBuilder::make(key: 'pagination-simple-full')->for(Post::class)->perPage(2)->simplePagination()
        ->paginate(DataTableState::fromArray(['page' => 2, 'perPage' => 2]));

    expect([$rows->pluck('id')->all(), $rows->hasMorePages()])->toBe([[3, 4], false]);
});

test('a page past the last one is clamped with a simple pagination too', function (int $page) {
    $this->createPosts(3);

    $rows = DataTableBuilder::make(key: 'pagination-simple-past')->for(Post::class)->perPage(2)->simplePagination()
        ->paginate(DataTableState::fromArray(['page' => $page, 'perPage' => 2]));

    expect([$rows->currentPage(), $rows->pluck('id')->all(), $rows->hasMorePages()])->toBe([2, [3], false]);
})->with([9, PHP_INT_MAX]);
