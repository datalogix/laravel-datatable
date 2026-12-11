<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Import\ColumnMapping;
use Datalogix\DataTable\Import\DataTableImporter;
use Datalogix\DataTable\Import\ImportResult;
use Datalogix\DataTable\Import\ImportRowError;
use Datalogix\DataTable\Tests\Fixtures\ArrayImportReader;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use RuntimeException;

uses(TestCase::class);

test('a blank upsert key creates a record instead of updating one without a key', function () {
    Post::forceCreate(['title' => 'No slug', 'slug' => null]);

    $result = importUpsertSafetyImport([['Title' => 'New', 'Slug' => '']]);

    expect([$result->created, $result->updated, $result->errorCount])->toBe([1, 0, 0]);
    expect(Post::orderBy('id')->pluck('title')->all())->toBe(['No slug', 'New']);
});

test('a blank upsert key creates a record in a fast upsert too', function () {
    Schema::table('posts', fn ($table) => $table->unique('slug'));
    Post::forceCreate(['title' => 'No slug', 'slug' => null]);

    $result = importUpsertSafetyImport([['Title' => 'New', 'Slug' => ''], ['Title' => 'Other', 'Slug' => 'other']], fast: true);

    expect([$result->created, $result->updated, $result->errorCount])->toBe([2, 0, 0]);
    expect(Post::orderBy('id')->pluck('title')->all())->toBe(['No slug', 'New', 'Other']);
});

test('a cast that throws fails its row only', function () {
    $errors = [];

    $result = importUpsertSafetyImport([['Title' => 'Bad', 'Slug' => 'bad'], ['Title' => 'Good', 'Slug' => 'good']], field: fn ($field) => $field->castUsing(fn ($value) => $value === 'Bad' ? throw new RuntimeException('Not a title') : $value), onRowError: function (ImportRowError $error) use (&$errors) {
        $errors[] = [$error->rowNumber, $error->messages[0]];
    });

    expect([$result->created, $result->errorCount])->toBe([1, 1]);
    expect($errors)->toBe([[2, 'This row could not be saved: Not a title']]);
});

test('a value fill using changes for a field of the file is filled like the files own', function () {
    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->importable(fn ($config) => $config
            ->field('title')
            ->field('is_admin')
            ->fillUsing(fn (array $row) => array_map(fn ($value) => is_string($value) ? trim($value) : $value, $row)));
    $config = $builder->getImportConfiguration();

    (new DataTableImporter)->run(
        $builder,
        $config,
        new ArrayImportReader(['Title', 'Admin'], [['Title' => ' Hello ', 'Admin' => '1 ']]),
        new ColumnMapping(['Title' => 'title', 'Admin' => 'is_admin'], array_keys($config->getFields())),
    );

    expect(Post::sole()->title)->toBe('Hello');
    expect((bool) Post::sole()->is_admin)->toBeFalse();
});

test('a blank primary key fill using keeps is left out of a fast insert', function () {
    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->importable(fn ($config) => $config
            ->field('title')
            ->upsert(['id'], fast: true)
            ->fillUsing(fn (array $row) => [...$row, 'id' => null]));
    $config = $builder->getImportConfiguration();

    DB::enableQueryLog();

    $result = (new DataTableImporter)->run(
        $builder,
        $config,
        new ArrayImportReader(['Title'], [['Title' => 'A'], ['Title' => 'B']]),
        new ColumnMapping(['Title' => 'title'], array_keys($config->getFields())),
    );

    $inserts = collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => str_starts_with(strtolower($sql), 'insert'));

    expect([$result->created, $result->errorCount])->toBe([2, 0]);
    expect($inserts)->toHaveCount(1);
    $this->assertStringNotContainsString('"id"', $inserts->first());
});

test('an upsert key is looked up and written as the model stores it', function (bool $fast) {
    Schema::table('posts', fn ($table) => $table->unique('slug'));

    $model = new class extends Post
    {
        protected $table = 'posts';

        protected function slug(): Attribute
        {
            return Attribute::set(fn (?string $value) => $value === null ? null : strtolower($value));
        }
    };

    $model::query()->forceCreate(['title' => 'Old', 'slug' => 'old']);

    $builder = DataTableBuilder::make(name: 'posts')
        ->for($model::class)
        ->importable(fn ($config) => $config->field('title')->field('slug')->upsert(['slug'], fast: $fast));
    $config = $builder->getImportConfiguration();

    $result = (new DataTableImporter)->run(
        $builder,
        $config,
        new ArrayImportReader(['Title', 'Slug'], [['Title' => 'Edited', 'Slug' => 'OLD'], ['Title' => 'New', 'Slug' => 'NEW']]),
        new ColumnMapping(['Title' => 'title', 'Slug' => 'slug'], array_keys($config->getFields())),
    );

    expect([$result->created, $result->updated, $result->errorCount])->toBe([1, 1, 0]);
    expect(Post::orderBy('id')->pluck('title', 'slug')->all())->toBe(['old' => 'Edited', 'new' => 'New']);
})->with('upsertSpeeds');

dataset('upsertSpeeds', fn () => ['row by row' => [false], 'fast' => [true]]);

test('a fast upsert runs beside a unique index on an expression', function () {
    DB::statement('create unique index posts_title_lower_unique on posts (lower(title))');
    Schema::table('posts', fn ($table) => $table->unique('slug'));
    Post::forceCreate(['title' => 'Old', 'slug' => 'old']);

    DB::enableQueryLog();

    $result = importUpsertSafetyImport([['Title' => 'Edited', 'Slug' => 'old'], ['Title' => 'New', 'Slug' => 'new']], fast: true);

    $unbounded = collect(DB::getQueryLog())->pluck('query')
        ->filter(fn ($sql) => str_starts_with(strtolower($sql), 'select') && str_contains($sql, '"posts"') && ! str_contains(strtolower($sql), 'where'));

    expect([$result->created, $result->updated, $result->errorCount])->toBe([1, 1, 0]);
    expect($unbounded)->toHaveCount(0);
});

test('a fast upsert writes only what the model lets be filled', function () {
    Schema::table('posts', fn ($table) => $table->unique('slug'));
    Post::forceCreate(['title' => 'Old', 'slug' => 'old']);

    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->importable(fn ($config) => $config->field('title')->field('slug')->field('is_admin')->upsert(['slug'], fast: true));
    $config = $builder->getImportConfiguration();

    (new DataTableImporter)->run(
        $builder,
        $config,
        new ArrayImportReader(['Title', 'Slug', 'Admin'], [['Title' => 'Old, edited', 'Slug' => 'old', 'Admin' => '1'], ['Title' => 'New', 'Slug' => 'new', 'Admin' => '1']]),
        new ColumnMapping(['Title' => 'title', 'Slug' => 'slug', 'Admin' => 'is_admin'], array_keys($config->getFields())),
    );

    expect(Post::orderBy('id')->pluck('title')->all())->toBe(['Old, edited', 'New']);
    expect(Post::orderBy('id')->pluck('is_admin')->map(fn ($value) => (int) $value)->all())->toBe([0, 0]);
});

test('a fast upsert writes through the model mutators', function () {
    Schema::table('posts', fn ($table) => $table->unique('slug'));
    Post::forceCreate(['title' => 'Old', 'slug' => 'old']);

    $model = new class extends Post
    {
        protected $table = 'posts';

        protected function title(): Attribute
        {
            return Attribute::set(fn (string $value) => strtoupper($value));
        }
    };

    $builder = DataTableBuilder::make(name: 'posts')
        ->for($model::class)
        ->importable(fn ($config) => $config->field('title')->field('slug')->upsert(['slug'], fast: true));
    $config = $builder->getImportConfiguration();

    (new DataTableImporter)->run(
        $builder,
        $config,
        new ArrayImportReader(['Title', 'Slug'], [['Title' => 'edited', 'Slug' => 'old'], ['Title' => 'new', 'Slug' => 'new']]),
        new ColumnMapping(['Title' => 'title', 'Slug' => 'slug'], array_keys($config->getFields())),
    );

    expect(Post::orderBy('id')->pluck('title')->all())->toBe(['EDITED', 'NEW']);
});

test('a fast upsert finds its keys when the table query selects other columns', function () {
    Schema::table('posts', fn ($table) => $table->unique('slug'));
    Post::forceCreate(['title' => 'Old', 'slug' => 'old']);

    $result = importUpsertSafetyImport([['Title' => 'Edited', 'Slug' => 'old']], fast: true, scope: fn ($query) => $query->select('id', 'title'));

    expect([$result->created, $result->updated, $result->errorCount])->toBe([0, 1, 0]);
    expect(Post::sole()->title)->toBe('Edited');
});

test('a key held by a record a global scope hides is refused as existing elsewhere', function () {
    Post::forceCreate(['title' => 'Hidden', 'slug' => 'hidden']);

    $model = new class extends Post
    {
        protected $table = 'posts';

        protected static function booted(): void
        {
            self::addGlobalScope('visible', fn ($query) => $query->where('title', '!=', 'Hidden'));
        }
    };

    $builder = DataTableBuilder::make(name: 'posts')
        ->for($model::class)
        ->importable(fn ($config) => $config->field('title')->field('slug')->upsert(['slug']));
    $config = $builder->getImportConfiguration();
    $errors = [];

    (new DataTableImporter)->run(
        $builder,
        $config,
        new ArrayImportReader(['Title', 'Slug'], [['Title' => 'Mine', 'Slug' => 'hidden']]),
        new ColumnMapping(['Title' => 'title', 'Slug' => 'slug'], array_keys($config->getFields())),
        onRowError: function (ImportRowError $error) use (&$errors) {
            $errors[] = $error->messages[0];
        },
    );

    $this->assertStringContainsString('already exists outside of this data table', $errors[0]);
    expect(Post::pluck('title')->all())->toBe(['Hidden']);
});

test('a fast upsert row sharing another unique value with another record is not upserted', function () {
    Schema::table('posts', function ($table) {
        $table->string('code')->nullable()->unique();
        $table->unique('slug');
    });

    Post::forceCreate(['title' => 'Mine', 'slug' => 'mine', 'code' => 'c1']);
    Post::forceCreate(['title' => 'Theirs', 'slug' => 'theirs', 'code' => 'c2']);

    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->importable(fn ($config) => $config->field('title')->field('slug')->field('code')->upsert(['code'], fast: true)->fillUsing(fn (array $row) => $row));
    $config = $builder->getImportConfiguration();

    // A statement that fails never reaches the query log: what was attempted is seen before it runs.
    $upserts = [];
    DB::connection()->beforeExecuting(function (string $query) use (&$upserts) {
        if (str_contains(strtolower($query), 'on conflict')) {
            $upserts[] = $query;
        }
    });

    $result = (new DataTableImporter)->run(
        $builder,
        $config,
        new ArrayImportReader(['Title', 'Slug', 'Code'], [['Title' => 'Taken over', 'Slug' => 'theirs', 'Code' => 'c1']]),
        new ColumnMapping(['Title' => 'title', 'Slug' => 'slug', 'Code' => 'code'], array_keys($config->getFields())),
    );

    // SQLite's ON CONFLICT targets the upsert key only: the statement is tried, fails on the slug's index,
    // and the row then fails on its own.
    expect($upserts)->toHaveCount(1);
    expect([$result->created, $result->updated, $result->errorCount])->toBe([0, 0, 1]);
    expect(Post::orderBy('id')->pluck('title')->all())->toBe(['Mine', 'Theirs']);
});

test('a fast upsert refuses a partial unique index', function () {
    DB::statement('create unique index posts_slug_unique on posts (slug) where slug is not null');

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('a partial one');

    importUpsertSafetyImport([['Title' => 'A', 'Slug' => 'a']], fast: true);
});

function importUpsertSafetyImport(array $rows, bool $fast = false, ?\Closure $field = null, ?\Closure $onRowError = null, ?\Closure $scope = null): ImportResult
{
    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->importable(fn ($config) => $config->field('title', $field)->field('slug')->upsert(['slug'], fast: $fast));

    if ($scope instanceof \Closure) {
        $builder->modifyQueryUsing($scope);
    }

    $config = $builder->getImportConfiguration();

    return (new DataTableImporter)->run(
        $builder,
        $config,
        new ArrayImportReader(['Title', 'Slug'], $rows),
        new ColumnMapping(['Title' => 'title', 'Slug' => 'slug'], array_keys($config->getFields())),
        onRowError: $onRowError,
    );
}
