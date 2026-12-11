<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Import\ColumnMapping;
use Datalogix\DataTable\Import\DataTableImporter;
use Datalogix\DataTable\Import\ImportResult;
use Datalogix\DataTable\Import\ImportRowError;
use Datalogix\DataTable\Tests\Fixtures\ArrayImportReader;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

uses(TestCase::class);

beforeEach(function () {
    $this->statements = [];
    Schema::table('posts', fn ($table) => $table->unique('slug'));

    DB::connection()->beforeExecuting(function (string $query) {
        $this->statements[] = strtolower($query);
    });
});

test('a chunk is written in one statement for its updates and one for its new rows', function () {
    Post::create(['title' => 'Old', 'slug' => 'a']);

    DB::enableQueryLog();

    $result = fastUpsertBatchImport([
        ['Title' => 'A, edited', 'Slug' => 'a'],
        ['Title' => 'B', 'Slug' => 'b'],
        ['Title' => 'C', 'Slug' => 'c'],
    ]);

    $writes = collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => str_starts_with(strtolower($sql), 'insert'));

    expect($writes)->toHaveCount(2);
    expect([$result->updated, $result->created, $result->errorCount])->toBe([1, 2, 0]);
    expect(Post::orderBy('slug')->pluck('title')->all())->toBe(['A, edited', 'B', 'C']);
});

test('a key of a record outside the table is refused and the rest still goes in', function () {
    Post::create(['title' => 'Hidden', 'slug' => 'hidden']);
    $errors = [];

    $result = fastUpsertBatchImport([['Title' => 'Overwritten', 'Slug' => 'hidden'], ['Title' => 'New', 'Slug' => 'new']], fn ($query) => $query->where('title', '!=', 'Hidden'), function (ImportRowError $error) use (&$errors) {
        $errors[] = $error->rowNumber;
    });

    expect([$result->updated, $result->created, $result->errorCount])->toBe([0, 1, 1]);
    expect($errors)->toBe([2]);
    expect(Post::where('slug', 'hidden')->value('title'))->toBe('Hidden');

    // Refused before the batch, which then goes in as one statement.
    expect(attempted('insert'))->toHaveCount(1);
});

test('a key twice in a chunk is written row by row', function () {
    $result = fastUpsertBatchImport([
        ['Title' => 'First', 'Slug' => 'same'],
        ['Title' => 'Second', 'Slug' => 'same'],
    ]);

    expect([$result->created, $result->updated, $result->errorCount])->toBe([1, 1, 0]);
    expect(Post::pluck('title')->all())->toBe(['Second']);

    // Never tried in one statement: the first row's insert is the only one.
    expect(attempted('insert'))->toHaveCount(1);
});

test('errors reach the report in file order', function () {
    Post::create(['title' => 'Hidden', 'slug' => 'hidden']);
    $errors = [];

    fastUpsertBatchImport([
        ['Title' => 'Overwritten', 'Slug' => 'hidden'],
        ['Title' => '', 'Slug' => 'invalid'],
        ['Title' => 'Fine', 'Slug' => 'fine'],
    ], fn ($query) => $query->where('title', '!=', 'Hidden'), function (ImportRowError $error) use (&$errors) {
        $errors[] = $error->rowNumber;
    });

    expect($errors)->toBe([2, 3]);
});

test('rows given other columns by fill using are written row by row', function () {
    $result = fastUpsertBatchImport([['Title' => 'Plain', 'Slug' => 'plain'], ['Title' => 'Special', 'Slug' => 'special']], fill: fn (array $row) => $row['slug'] === 'special' ? [...$row, 'is_admin' => true] : $row);

    expect([$result->created, $result->errorCount])->toBe([2, 0]);
    expect(Post::orderBy('slug')->pluck('slug')->all())->toBe(['plain', 'special']);
});

test('a batch the database refuses is retried row by row so each row fails alone', function () {
    $result = fastUpsertBatchImport([['Title' => 'A', 'Slug' => 'a'], ['Title' => 'B', 'Slug' => 'b']], fill: fn (array $row) => [...$row, 'no_such_column' => 1]);

    expect([$result->created, $result->errorCount])->toBe([0, 2]);
});

test('rows missing the upsert key are left to the row by row errors', function () {
    $result = fastUpsertBatchImport([['Title' => 'A', 'Slug' => 'a']], fill: fn (array $row) => array_diff_key($row, ['slug' => true]));

    expect($result->errorCount)->toBe(1);
});

test('a fill using that throws fails its row only', function () {
    $result = fastUpsertBatchImport([['Title' => 'Bad', 'Slug' => 'bad'], ['Title' => 'Good', 'Slug' => 'good']], fill: fn (array $row) => $row['slug'] === 'bad' ? throw new \RuntimeException('nope') : $row);

    expect([$result->created, $result->errorCount])->toBe([1, 1]);
});

test('a row without an id falling back row by row is still inserted fast', function () {
    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->importable(fn ($config) => $config
            ->upsert(['id'], fast: true)
            ->fillUsing(fn (array $row) => $row['title'] === 'Odd' ? [...$row, 'is_admin' => true] : $row));
    $config = $builder->getImportConfiguration();

    $result = (new DataTableImporter)->run(
        $builder,
        $config,
        new ArrayImportReader(['ID', 'Title'], [['ID' => '', 'Title' => 'Even'], ['ID' => '', 'Title' => 'Odd']]),
        new ColumnMapping(['ID' => 'id', 'Title' => 'title'], array_keys($config->getFields())),
    );

    expect([$result->created, $result->errorCount])->toBe([2, 0]);
    expect(Post::orderBy('id')->pluck('title')->all())->toBe(['Even', 'Odd']);
});

test('a row whose key fails is reported once when the chunk falls back row by row', function () {
    $errors = [];

    $result = fastUpsertBatchImport([
        ['Title' => 'Bad', 'Slug' => 'bad'],
        ['Title' => 'First', 'Slug' => 'same'],
        ['Title' => 'Second', 'Slug' => 'same'],
    ], onRowError: function (ImportRowError $error) use (&$errors) {
        $errors[] = $error->rowNumber;
    }, model: PostWithStrictSlug::class);

    expect($errors)->toBe([2]);
    expect([$result->created, $result->errorCount])->toBe([1, 1]);
    expect(Post::pluck('title')->all())->toBe(['Second']);
});

test('a fast insert fills the models unique ids', function () {
    Schema::table('posts', fn ($table) => $table->uuid('uuid')->nullable());

    $result = fastUpsertBatchImport([['Title' => 'A', 'Slug' => 'a']], model: PostWithUuid::class);

    expect([$result->created, $result->errorCount])->toBe([1, 0]);
    expect(Str::isUuid(Post::where('slug', 'a')->value('uuid')))->toBeTrue();
});

test('a fast upsert row the model refuses to fill fails on its own', function () {
    $errors = [];

    $result = fastUpsertBatchImport([['Title' => 'Refused', 'Slug' => 'refused'], ['Title' => 'Fine', 'Slug' => 'fine']], onRowError: function (ImportRowError $error) use (&$errors) {
        $errors[] = $error->rowNumber;
    }, model: PostRefusingTitle::class);

    expect([$result->created, $result->errorCount])->toBe([1, 1]);
    expect($errors)->toBe([2]);
    expect(Post::pluck('slug')->all())->toBe(['fine']);
});

test('a key hidden by a global scope never reaches the batch', function () {
    Post::create(['title' => 'Hidden', 'slug' => 'hidden']);

    $result = fastUpsertBatchImport([['Title' => 'Overwritten', 'Slug' => 'hidden'], ['Title' => 'New', 'Slug' => 'new']], model: PostHiddenByGlobalScope::class);

    expect([$result->created, $result->updated, $result->errorCount])->toBe([1, 0, 1]);
    expect(attempted('insert'))->toHaveCount(1);
    expect(Post::where('slug', 'hidden')->value('title'))->toBe('Hidden');
});

test('a fast upsert finds its keys through a table query with a join', function () {
    Schema::create('tags', function ($table) {
        $table->id();
        $table->foreignId('post_id');
        $table->string('slug');
    });

    $post = Post::create(['title' => 'Old', 'slug' => 'old']);
    DB::table('tags')->insert(['post_id' => $post->id, 'slug' => 'tag']);

    // tags.slug next to posts.slug: the keys are looked up by their qualified columns.
    $result = fastUpsertBatchImport([['Title' => 'Edited', 'Slug' => 'old']], fn ($query) => $query->join('tags', 'tags.post_id', '=', 'posts.id')->select('posts.*'));

    expect([$result->created, $result->updated, $result->errorCount])->toBe([0, 1, 0]);
    expect($post->fresh()->title)->toBe('Edited');
});

test('new rows with as many but other columns are not written askew', function () {
    $result = fastUpsertBatchImport([['Title' => 'A', 'Slug' => 'a'], ['Title' => 'B', 'Slug' => 'b']], fill: fn (array $row) => $row['slug'] === 'a' ? [...$row, 'is_admin' => true] : [...$row, 'id' => 50]);

    expect([$result->created, $result->errorCount])->toBe([2, 0]);
    expect([Post::where('slug', 'b')->value('id'), (int) Post::where('slug', 'b')->value('is_admin')])->toBe([50, 0]);
    expect((int) Post::where('slug', 'a')->value('is_admin'))->toBe(1);
});

test('updated rows with as many but other columns are not written askew', function () {
    Post::create(['title' => 'A', 'slug' => 'a']);
    $b = Post::create(['title' => 'B', 'slug' => 'b']);

    $result = fastUpsertBatchImport([['Title' => 'A, edited', 'Slug' => 'a'], ['Title' => 'B, edited', 'Slug' => 'b']], fill: fn (array $row) => $row['slug'] === 'a' ? [...$row, 'is_admin' => true] : [...$row, 'id' => $b->id]);

    expect([$result->created, $result->updated, $result->errorCount])->toBe([0, 2, 0]);
    expect((int) $b->fresh()->is_admin)->toBe(0);
    expect((int) Post::where('slug', 'a')->value('is_admin'))->toBe(1);
});

test('a batch upsert only updates the columns it was given', function () {
    Post::forceCreate(['title' => 'Old', 'slug' => 'a', 'is_admin' => false]);

    $result = fastUpsertBatchImport([['Title' => 'Edited', 'Slug' => 'a']], fill: fn (array $row) => [...$row, 'is_admin' => true], update: ['title']);

    expect([$result->created, $result->updated, $result->errorCount])->toBe([0, 1, 0]);
    expect([Post::sole()->title, (int) Post::sole()->is_admin])->toBe(['Edited', 0]);
});

test('a row by row fast update only updates the columns it was given', function () {
    Post::forceCreate(['title' => 'Old', 'slug' => 'a', 'is_admin' => false]);

    // The key twice: the chunk goes row by row.
    $result = fastUpsertBatchImport([['Title' => 'First', 'Slug' => 'a'], ['Title' => 'Second', 'Slug' => 'a']], fill: fn (array $row) => [...$row, 'is_admin' => true], update: ['title']);

    expect([$result->created, $result->updated, $result->errorCount])->toBe([0, 2, 0]);
    expect([Post::sole()->title, (int) Post::sole()->is_admin])->toBe(['Second', 0]);
});

test('a row failed before a row missing its key is reported once', function () {
    $errors = [];

    $result = fastUpsertBatchImport([['Title' => 'Bad', 'Slug' => 'bad'], ['Title' => 'Keyless', 'Slug' => 'keyless']], onRowError: function (ImportRowError $error) use (&$errors) {
        $errors[] = $error->rowNumber;
    }, fill: fn (array $row) => $row['slug'] === 'keyless' ? array_diff_key($row, ['slug' => true]) : $row, model: PostWithStrictSlug::class);

    expect($errors)->toBe([2, 3]);
    expect($result->errorCount)->toBe(2);
});

test('a primary key of blanks is inserted without it', function () {
    $result = importById([['ID' => '  ', 'Title' => 'New']]);

    expect([$result->created, $result->errorCount])->toBe([1, 0]);
    expect(attempted('insert'))->toHaveCount(1);
    $this->assertStringNotContainsString('"id"', attempted('insert')[0]);
});

test('a key of blanks never updates the record holding those blanks', function () {
    Post::create(['title' => 'Kept', 'slug' => '  ']);

    $result = fastUpsertBatchImport([['Title' => 'Overwritten', 'Slug' => '  ']]);

    expect([$result->created, $result->updated, $result->errorCount])->toBe([0, 0, 1]);
    expect(Post::sole()->title)->toBe('Kept');
});

test('numeric looking slugs are compared as text', function () {
    // Only an integer key is read in its canonical form: "7" and "007" are two slugs.
    $result = fastUpsertBatchImport([['Title' => 'Seven', 'Slug' => '7'], ['Title' => 'Double-o seven', 'Slug' => '007']]);

    expect([$result->created, $result->updated, $result->errorCount])->toBe([2, 0, 0]);
    expect(attempted('insert'))->toHaveCount(1);
});

test('a text primary key is compared as text', function () {
    Schema::create('codes', function ($table) {
        $table->string('code')->primary();
        $table->string('title');
        $table->timestamps();
    });

    DB::table('codes')->insert([['code' => '7', 'title' => 'Old'], ['code' => '007', 'title' => 'Old']]);

    $builder = DataTableBuilder::make(name: 'codes')
        ->for(TextKeyedCode::class)
        ->column(TextColumn::make('code'))
        ->column(TextColumn::make('title'))
        ->importable(fn ($config) => $config->upsert(['code'], fast: true));
    $config = $builder->getImportConfiguration();
    $this->statements = [];

    $result = (new DataTableImporter)->run(
        $builder,
        $config,
        new ArrayImportReader(['Code', 'Title'], [['Code' => '7', 'Title' => 'Seven'], ['Code' => '007', 'Title' => 'Bond']]),
        new ColumnMapping(['Code' => 'code', 'Title' => 'title'], array_keys($config->getFields())),
    );

    // Two records, upserted in one statement.
    expect([$result->updated, $result->created, $result->errorCount])->toBe([2, 0, 0]);
    expect(DB::table('codes')->orderBy('code')->pluck('title', 'code')->all())->toBe(['007' => 'Bond', '7' => 'Seven']);
    expect(array_filter($this->statements, fn (string $sql) => str_contains($sql, 'on conflict')))->toHaveCount(1);
});

test('a key with an integer cast is compared in its canonical form', function () {
    Schema::table('posts', fn ($table) => $table->integer('code')->nullable()->unique());
    Post::forceCreate(['title' => 'Old', 'slug' => 'old', 'code' => 7]);

    $builder = DataTableBuilder::make(name: 'posts')
        ->for(PostWithIntegerCode::class)
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('code'))
        ->importable(fn ($config) => $config->upsert(['code'], fast: true));
    $config = $builder->getImportConfiguration();
    $this->statements = [];

    $result = (new DataTableImporter)->run(
        $builder,
        $config,
        new ArrayImportReader(['Code', 'Title'], [['Code' => '007', 'Title' => 'New']]),
        new ColumnMapping(['Code' => 'code', 'Title' => 'title'], array_keys($config->getFields())),
    );

    expect([$result->created, $result->updated, $result->errorCount])->toBe([0, 1, 0]);
    expect(Post::sole()->title)->toBe('New');
    expect(attempted('insert'))->toHaveCount(0);
});

test('a fast update writes none of the models default attributes', function () {
    Post::forceCreate(['title' => 'Old', 'slug' => 'a', 'is_admin' => true]);

    $result = fastUpsertBatchImport([['Title' => 'Edited', 'Slug' => 'a']], model: PostWithDefaultAdmin::class);

    expect([$result->created, $result->updated, $result->errorCount])->toBe([0, 1, 0]);
    expect([Post::sole()->title, (int) Post::sole()->is_admin])->toBe(['Edited', 1]);
});

test('a row by row fast update writes none of the models default attributes', function () {
    Post::forceCreate(['title' => 'Old', 'slug' => 'a', 'is_admin' => true]);

    $result = fastUpsertBatchImport([['Title' => 'First', 'Slug' => 'a'], ['Title' => 'Second', 'Slug' => 'a']], model: PostWithDefaultAdmin::class);

    expect([$result->created, $result->updated, $result->errorCount])->toBe([0, 2, 0]);
    expect([Post::sole()->title, (int) Post::sole()->is_admin])->toBe(['Second', 1]);
});

test('an upsert key the model will not fill is looked up as the file has it', function () {
    Post::create(['title' => 'Old', 'slug' => 'a']);

    // Not as the model's default slug.
    $result = fastUpsertBatchImport([['Title' => 'Edited', 'Slug' => 'a']], model: PostWithGuardedDefaultSlug::class);

    expect([$result->created, $result->updated, $result->errorCount])->toBe([0, 1, 0]);
    expect(Post::sole()->title)->toBe('Edited');
});

test('a forced upsert key is never filled', function () {
    // The model refuses to fill the slug: forced, it is looked up as the model stores it.
    Model::preventSilentlyDiscardingAttributes(true);

    try {
        Post::create(['title' => 'Old', 'slug' => 'a']);

        $builder = DataTableBuilder::make(name: 'posts')
            ->for(PostWithGuardedLowercaseSlug::class)
            ->column(TextColumn::make('title'))
            ->importable(fn ($config) => $config->upsert(['slug'], fast: true)->fillUsing(fn (array $row) => [...$row, 'slug' => 'A']));
        $config = $builder->getImportConfiguration();

        $result = (new DataTableImporter)->run(
            $builder,
            $config,
            new ArrayImportReader(['Title'], [['Title' => 'Edited']]),
            new ColumnMapping(['Title' => 'title'], array_keys($config->getFields())),
        );

        expect([$result->created, $result->updated, $result->errorCount])->toBe([0, 1, 0]);
        expect(Post::sole()->title)->toBe('Edited');
    } finally {
        Model::preventSilentlyDiscardingAttributes(false);
    }
});

test('the keys of a refused row are named in the order of the upsert keys', function () {
    Schema::table('posts', fn ($table) => $table->unique(['slug', 'title']));
    Post::create(['title' => 'Hidden', 'slug' => 'hidden']);
    $errors = [];

    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('slug'))
        ->modifyQueryUsing(fn ($query) => $query->where('title', '!=', 'Hidden'))
        ->importable(fn ($config) => $config->upsert(['slug', 'title']));
    $config = $builder->getImportConfiguration();

    // The file has the title first.
    (new DataTableImporter)->run(
        $builder,
        $config,
        new ArrayImportReader(['Title', 'Slug'], [['Title' => 'Hidden', 'Slug' => 'hidden']]),
        new ColumnMapping(['Title' => 'title', 'Slug' => 'slug'], array_keys($config->getFields())),
        onRowError: function (ImportRowError $error) use (&$errors) {
            $errors[] = $error->messages[0];
        },
    );

    $this->assertStringContainsString('[slug, title]', $errors[0]);
});

test('a fast upsert fires no model events even row by row', function () {
    Post::create(['title' => 'Old', 'slug' => 'a']);
    PostCountingSaves::$saving = 0;

    $result = fastUpsertBatchImport([['Title' => 'First', 'Slug' => 'a'], ['Title' => 'Second', 'Slug' => 'a'], ['Title' => 'New', 'Slug' => 'b'], ['Title' => 'Newer', 'Slug' => 'b']], model: PostCountingSaves::class);

    expect([$result->created, $result->updated, $result->errorCount])->toBe([1, 3, 0]);
    expect(PostCountingSaves::$saving)->toBe(0);
});

test('a row by row fast update leaves the key as stored', function () {
    Schema::drop('posts');
    DB::statement('create table posts (id integer primary key autoincrement not null, title varchar not null, slug varchar collate nocase unique, is_admin tinyint(1) not null default 0, created_at datetime, updated_at datetime)');
    Post::create(['title' => 'Old', 'slug' => 'Old']);

    $result = fastUpsertBatchImport([['Title' => 'Edited', 'Slug' => 'old']]);

    expect([$result->created, $result->updated, $result->errorCount])->toBe([0, 1, 0]);
    expect([Post::sole()->title, Post::sole()->slug])->toBe(['Edited', 'Old']);
});

test('a row by row fast update with nothing to write runs no update', function () {
    Post::create(['title' => 'Old', 'slug' => 'a']);

    $result = fastUpsertBatchImport([['Title' => 'First', 'Slug' => 'a'], ['Title' => 'Second', 'Slug' => 'a']], model: PostWithoutTimestamps::class, update: ['is_admin']);

    expect([$result->created, $result->updated, $result->errorCount])->toBe([0, 2, 0]);
    expect(Post::sole()->title)->toBe('Old');
});

test('a row by row fast update with nothing to write still touches the record', function () {
    Carbon::setTestNow('2020-01-01 00:00:00');

    try {
        Post::create(['title' => 'Old', 'slug' => 'a']);
        Carbon::setTestNow('2021-01-01 00:00:00');

        fastUpsertBatchImport([['Title' => 'First', 'Slug' => 'a'], ['Title' => 'Second', 'Slug' => 'a']], update: ['is_admin']);
    } finally {
        Carbon::setTestNow();
    }

    expect([Post::sole()->title, Post::sole()->updated_at->toDateTimeString()])->toBe(['Old', '2021-01-01 00:00:00']);
});

test('a row by row fast insert sets the timestamps', function () {
    fastUpsertBatchImport([['Title' => 'First', 'Slug' => 'a'], ['Title' => 'Second', 'Slug' => 'a']]);

    expect(Post::sole()->created_at)->not->toBeNull();
});

test('a fast insert sets the timestamps', function () {
    Carbon::setTestNow('2020-01-01 00:00:00');

    try {
        fastUpsertBatchImport([['Title' => 'A', 'Slug' => 'a']]);
    } finally {
        Carbon::setTestNow();
    }

    expect([Post::sole()->created_at->toDateTimeString(), Post::sole()->updated_at->toDateTimeString()])->toBe(['2020-01-01 00:00:00', '2020-01-01 00:00:00']);
});

test('a fast insert keeps the timestamps fill using forces', function () {
    fastUpsertBatchImport([['Title' => 'A', 'Slug' => 'a']], fill: fn (array $row) => [...$row, 'created_at' => '2001-01-01 00:00:00', 'updated_at' => '2002-02-02 00:00:00']);

    expect([Post::sole()->created_at->toDateTimeString(), Post::sole()->updated_at->toDateTimeString()])->toBe(['2001-01-01 00:00:00', '2002-02-02 00:00:00']);
});

test('a fast insert keeps the unique id fill using forces', function () {
    Schema::table('posts', fn ($table) => $table->uuid('uuid')->nullable());

    fastUpsertBatchImport([['Title' => 'A', 'Slug' => 'a']], fill: fn (array $row) => [...$row, 'uuid' => '00000000-0000-4000-8000-000000000000'], model: PostWithUuid::class);

    expect(Post::sole()->uuid)->toBe('00000000-0000-4000-8000-000000000000');
});

/**
 * The statements attempted on the posts table that start with $verb, upserts (ON CONFLICT) left out.
 *
 * @return array<int, string>
 */
function attempted(string $verb): array
{
    return array_values(array_filter(test()->target->statements, fn (string $sql) => str_starts_with($sql, $verb) && str_contains($sql, '"posts"') && ! str_contains($sql, 'on conflict')));
}

function importById(array $rows): ImportResult
{
    test()->target->statements = [];

    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->importable(fn ($config) => $config->upsert(['id'], fast: true));
    $config = $builder->getImportConfiguration();

    return (new DataTableImporter)->run(
        $builder,
        $config,
        new ArrayImportReader(['ID', 'Title'], $rows),
        new ColumnMapping(['ID' => 'id', 'Title' => 'title'], array_keys($config->getFields())),
    );
}

/**
 * @param  class-string<Post>  $model
 */
function fastUpsertBatchImport(array $rows, ?\Closure $scope = null, ?\Closure $onRowError = null, ?\Closure $fill = null, string $model = Post::class, ?array $update = null): ImportResult
{
    test()->target->statements = [];

    $builder = DataTableBuilder::make(name: 'posts')
        ->for($model)
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('slug'))
        ->importable(fn ($config) => $config
            ->field('title', fn ($field) => $field->required())
            ->upsert(['slug'], $update, fast: true)
            ->fillUsing($fill ?? fn (array $row) => $row));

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

class PostWithStrictSlug extends Post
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

class PostWithUuid extends Post
{
    use HasUuids;

    protected $table = 'posts';

    public function uniqueIds(): array
    {
        return ['uuid'];
    }
}

class PostRefusingTitle extends Post
{
    protected $table = 'posts';

    public function fill(array $attributes)
    {
        if (($attributes['title'] ?? null) === 'Refused') {
            throw new MassAssignmentException('This title is not allowed.');
        }

        return parent::fill($attributes);
    }
}

class PostHiddenByGlobalScope extends Post
{
    protected $table = 'posts';

    protected static function booted(): void
    {
        static::addGlobalScope('visible', fn ($query) => $query->where('title', '!=', 'Hidden'));
    }
}

class PostWithIntegerCode extends Post
{
    protected $table = 'posts';

    protected $fillable = ['title', 'slug', 'code'];

    protected $casts = ['code' => 'integer'];
}

class PostWithDefaultAdmin extends Post
{
    protected $table = 'posts';

    protected $attributes = ['is_admin' => false];
}

class PostWithGuardedLowercaseSlug extends Post
{
    protected $table = 'posts';

    protected $fillable = ['title'];

    public function setSlugAttribute(?string $value): void
    {
        $this->attributes['slug'] = $value === null ? null : strtolower($value);
    }
}

class PostWithGuardedDefaultSlug extends Post
{
    protected $table = 'posts';

    protected $fillable = ['title'];

    protected $attributes = ['slug' => 'default'];
}

class PostWithoutTimestamps extends Post
{
    protected $table = 'posts';

    public $timestamps = false;
}

class PostCountingSaves extends Post
{
    public static int $saving = 0;

    protected $table = 'posts';

    protected static function booted(): void
    {
        static::saving(function () {
            static::$saving++;
        });
    }
}

class TextKeyedCode extends Model
{
    public $incrementing = false;

    protected $table = 'codes';

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    protected $fillable = ['code', 'title'];
}
