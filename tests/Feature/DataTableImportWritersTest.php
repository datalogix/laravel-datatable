<?php

namespace Datalogix\DataTable\Tests\Feature;

use Closure;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Import\ColumnMapping;
use Datalogix\DataTable\Import\DataTableImporter;
use Datalogix\DataTable\Import\ImportResult;
use Datalogix\DataTable\Import\ImportRowError;
use Datalogix\DataTable\Tests\Fixtures\ArrayImportReader;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

uses(TestCase::class);

beforeEach(function () {
    $this->statements = [];

    DB::connection()->beforeExecuting(function (string $query, array $bindings) {
        $this->statements[] = ['sql' => strtolower($query), 'bindings' => count($bindings)];
    });
});

test('a fast upsert splits a chunk into as many statements as the database takes', function () {
    Schema::table('posts', fn ($table) => $table->unique('slug'));
    $rows = array_map(fn (int $i) => ['Title' => "Post {$i}", 'Slug' => "post-{$i}"], range(1, 600));

    $result = writersImport($rows, fast: true, chunkSize: 1000);

    $inserts = array_filter($this->statements, fn (array $statement) => str_starts_with($statement['sql'], 'insert into "posts"'));

    expect([$result->created, $result->errorCount])->toBe([600, 0])
        ->and(count($inserts))->toBeGreaterThan(1)
        ->and(max(array_column($inserts, 'bindings')))->toBeLessThanOrEqual(999)
        ->and(Post::count())->toBe(600);
});

test('a fast upsert counts the timestamps eloquent adds when it splits a chunk, so no statement goes over', function () {
    Schema::table('posts', fn ($table) => $table->unique('slug'));
    Log::spy();

    foreach (range(1, 600) as $i) {
        Post::create(['title' => "Old {$i}", 'slug' => "post-{$i}"]);
    }

    $this->statements = [];
    $rows = array_map(fn (int $i) => ['Title' => "Post {$i}", 'Slug' => "post-{$i}"], range(1, 600));

    $result = writersImport($rows, fast: true, chunkSize: 1000);

    $upserts = array_filter($this->statements, fn (array $statement) => str_starts_with($statement['sql'], 'insert into "posts"'));

    expect([$result->updated, $result->errorCount])->toBe([600, 0])
        ->and(max(array_column($upserts, 'bindings')))->toBeLessThanOrEqual(999)
        ->and(Post::where('title', 'like', 'Post %')->count())->toBe(600);

    Log::shouldNotHaveReceived('warning');
});

test('a fast statement the database refuses is split until only the bad row is left to fail alone', function () {
    Schema::table('posts', fn ($table) => $table->unique('slug'));
    Log::spy();
    $errors = [];

    $result = writersImport(
        [['Title' => 'A', 'Slug' => 'a'], ['Title' => 'B', 'Slug' => 'b'], ['Title' => 'C', 'Slug' => 'c'], ['Title' => 'D', 'Slug' => 'd']],
        fast: true,
        fill: fn (array $row) => $row['slug'] === 'c' ? [...$row, 'title' => null] : $row,
        onRowError: function (ImportRowError $error) use (&$errors) {
            $errors[] = $error->rowNumber;
        },
    );

    $inserts = array_filter($this->statements, fn (array $statement) => str_starts_with($statement['sql'], 'insert into "posts"'));

    expect([$result->created, $result->errorCount])->toBe([3, 1])
        ->and($errors)->toBe([4])
        ->and(Post::orderBy('slug')->pluck('slug')->all())->toBe(['a', 'b', 'd'])
        // All four, then a+b and c+d, then c and d, then c once more on its own for its error.
        ->and(array_map(fn (array $statement) => $statement['bindings'], array_values($inserts)))->toBe([16, 8, 8, 4, 4, 4]);

    Log::shouldHaveReceived('warning')->once();
});

test('a row by row upsert looks the chunk keys up at once, then reads each record as its row is saved', function () {
    foreach (['a', 'b', 'c'] as $slug) {
        Post::create(['title' => strtoupper($slug), 'slug' => $slug]);
    }

    $result = writersImport([['Title' => 'A2', 'Slug' => 'a'], ['Title' => 'B2', 'Slug' => 'b'], ['Title' => 'C2', 'Slug' => 'c']]);

    $selects = array_filter($this->statements, fn (array $statement) => str_starts_with($statement['sql'], 'select'));

    // One lookup of the keys, then one read per record: no lookup of its key per row.
    expect([$result->updated, $result->created, $result->errorCount])->toBe([3, 0, 0])
        ->and($selects)->toHaveCount(4)
        ->and(Post::orderBy('slug')->pluck('title')->all())->toBe(['A2', 'B2', 'C2']);
});

test('a row by row upsert reads a record as it is when its row is saved, after what the rows before it changed', function () {
    $first = Post::create(['title' => 'First', 'slug' => 'a']);
    Post::create(['title' => 'Old', 'slug' => 'b']);

    // The first row's save changes the second row's record, which the file sets back to its old title.
    WritersPostTouchingAnother::$after = fn () => Post::where('slug', 'b')->update(['title' => 'Changed']);

    try {
        $result = writersImport([['Title' => 'First 2', 'Slug' => 'a'], ['Title' => 'Old', 'Slug' => 'b']], model: WritersPostTouchingAnother::class);
    } finally {
        WritersPostTouchingAnother::$after = null;
    }

    expect([$result->updated, $result->errorCount])->toBe([2, 0])
        ->and($first->fresh()->title)->toBe('First 2')
        ->and(Post::where('slug', 'b')->value('title'))->toBe('Old');
});

test('a value the database refuses in the chunk lookup sends every row to its own lookup, where only its row fails', function (bool $fast) {
    Schema::table('posts', fn ($table) => $table->unique('slug'));
    Post::create(['title' => 'Old', 'slug' => 'good']);

    // As Postgres refuses "abc" for an integer column: here, any lookup holding the value "refused".
    DB::connection()->beforeExecuting(function (string $query, array $bindings, $connection): void {
        if (str_starts_with($query, 'select') && in_array('refused', $bindings, true)) {
            throw new QueryException($connection->getName(), $query, $bindings, new \PDOException('invalid input syntax'));
        }
    });

    $result = writersImport([['Title' => 'Bad', 'Slug' => 'refused'], ['Title' => 'Good', 'Slug' => 'good'], ['Title' => 'New', 'Slug' => 'new']], fast: $fast);

    expect([$result->updated, $result->created, $result->errorCount])->toBe([1, 1, 1])
        ->and(Post::where('slug', 'good')->value('title'))->toBe('Good')
        ->and(Post::where('slug', 'new')->exists())->toBeTrue();
})->with(['row by row' => false, 'fast' => true]);

test('a row by row upsert writes a key twice in a chunk in file order, the second from the first ones write', function () {
    Post::create(['title' => 'Old', 'slug' => 'a', 'is_admin' => false]);

    $result = writersImport([['Title' => 'First', 'Slug' => 'a'], ['Title' => 'Second', 'Slug' => 'a']]);

    expect([$result->updated, $result->created, $result->errorCount])->toBe([2, 0, 0])
        ->and(Post::where('slug', 'a')->sole()->title)->toBe('Second');
});

test('a row by row upsert leaves a key several records share to its own lookup', function () {
    Post::create(['title' => 'One', 'slug' => 'a']);
    Post::create(['title' => 'Two', 'slug' => 'a']);

    $result = writersImport([['Title' => 'Edited', 'Slug' => 'a']]);

    expect([$result->updated, $result->created])->toBe([1, 0])
        ->and(Post::where('slug', 'a')->orderBy('id')->pluck('title')->all())->toContain('Edited');
});

test('a row by row upsert leaves a record its model query hides to its own lookup', function () {
    $post = Post::create(['title' => 'Hidden', 'slug' => 'a']);

    $result = writersImport([['Title' => 'Edited', 'Slug' => 'a']], model: WritersPostHiddenByGlobalScope::class, scope: fn ($query) => $query->withoutGlobalScopes());

    expect([$result->updated, $result->errorCount])->toBe([0, 1])
        ->and($post->fresh()->title)->toBe('Hidden');
});

test('a row by row upsert row whose key fails to fill is looked up on its own and fails alone', function () {
    Post::create(['title' => 'Old', 'slug' => 'good']);

    $result = writersImport([['Title' => 'Bad', 'Slug' => 'bad'], ['Title' => 'Good', 'Slug' => 'good']], model: PostWithForbiddenSlug::class);

    expect([$result->updated, $result->errorCount])->toBe([1, 1])
        ->and(Post::where('slug', 'good')->value('title'))->toBe('Good');
});

/**
 * @param  class-string<Post>  $model
 */
function writersImport(array $rows, bool $fast = false, int $chunkSize = 200, ?Closure $fill = null, ?Closure $onRowError = null, string $model = Post::class, ?Closure $scope = null): ImportResult
{
    $builder = DataTableBuilder::make(name: 'posts')
        ->for($model)
        ->importable(fn ($config) => $config
            ->field('title', fn ($field) => $field->required())
            ->field('slug')
            ->chunkSize($chunkSize)
            ->upsert(['slug'], fast: $fast)
            ->fillUsing($fill ?? fn (array $row) => $row));

    if ($scope instanceof Closure) {
        $builder->modifyQueryUsing($scope);
    }

    $config = $builder->getImportConfiguration();
    test()->target->statements = [];

    return (new DataTableImporter)->run(
        $builder,
        $config,
        new ArrayImportReader(['Title', 'Slug'], $rows),
        new ColumnMapping(['Title' => 'title', 'Slug' => 'slug'], array_keys($config->getFields())),
        onRowError: $onRowError,
    );
}

class PostWithForbiddenSlug extends Post
{
    protected $table = 'posts';

    public function setSlugAttribute(?string $value): void
    {
        if ($value === 'bad') {
            throw new \RuntimeException('This slug is not allowed.');
        }

        $this->attributes['slug'] = $value;
    }
}

class WritersPostHiddenByGlobalScope extends Post
{
    protected $table = 'posts';

    protected static function booted(): void
    {
        static::addGlobalScope('visible', fn ($query) => $query->where('title', '!=', 'Hidden'));
    }
}

class WritersPostTouchingAnother extends Post
{
    protected $table = 'posts';

    public static ?Closure $after = null;

    protected static function booted(): void
    {
        static::saved(function (self $post): void {
            if ($post->slug === 'a' && static::$after instanceof Closure) {
                (static::$after)();
            }
        });
    }
}
