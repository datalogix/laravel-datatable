<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Exceptions\ImportRowRejectedException;
use Datalogix\DataTable\Import\ColumnMapping;
use Datalogix\DataTable\Import\DataTableImporter;
use Datalogix\DataTable\Import\ImportResult;
use Datalogix\DataTable\Tests\Fixtures\ArrayImportReader;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use LogicException;

uses(TestCase::class);

test('it never persists fields that were not registered as importable', function () {
    Model::preventSilentlyDiscardingAttributes(true);

    try {
        $builder = importerBuilder();
        $config = $builder->getImportConfiguration();

        $mapping = new ColumnMapping(
            ['Name' => 'title', 'Is Admin' => 'is_admin'],
            array_keys($config->getFields()),
        );

        $reader = new ArrayImportReader(['Name', 'Is Admin'], [
            ['Name' => 'Hello world', 'Is Admin' => '1'],
        ]);

        $result = (new DataTableImporter)->run($builder, $config, $reader, $mapping);

        expect($result->created)->toBe(1);
        expect($result->errorCount)->toBe(0);

        $post = Post::sole();
        expect($post->title)->toBe('Hello world');
        expect((bool) $post->is_admin)->toBeFalse();
    } finally {
        Model::preventSilentlyDiscardingAttributes(false);
    }
});

test('it refuses to run when nothing is mapped', function () {
    $builder = importerBuilder();
    $config = $builder->getImportConfiguration();

    $mapping = new ColumnMapping(['Name' => ''], array_keys($config->getFields()));
    $reader = new ArrayImportReader(['Name'], [['Name' => 'Hello world']]);

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('No file columns are mapped to an importable field.');

    (new DataTableImporter)->run($builder, $config, $reader, $mapping);
});

test('it refuses to run when two columns target the same field', function () {
    $builder = importerBuilder();
    $config = $builder->getImportConfiguration();

    $mapping = new ColumnMapping(
        ['First' => 'title', 'Second' => 'title'],
        array_keys($config->getFields()),
    );
    $reader = new ArrayImportReader(['First', 'Second'], [['First' => 'A', 'Second' => 'B']]);

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('Multiple file columns are mapped to the same field: title.');

    (new DataTableImporter)->run($builder, $config, $reader, $mapping);
});

test('a failing row is reported without aborting the rest of the import', function () {
    $builder = importerBuilder(fn ($field) => $field->required());
    $config = $builder->getImportConfiguration();

    $mapping = new ColumnMapping(['Name' => 'title'], array_keys($config->getFields()));
    $reader = new ArrayImportReader(['Name'], [
        ['Name' => ''],
        ['Name' => 'Valid title'],
    ]);

    $errors = [];
    $result = (new DataTableImporter)->run($builder, $config, $reader, $mapping, onRowError: function ($error) use (&$errors) {
        $errors[] = $error;
    });

    expect($result->created)->toBe(1);
    expect($result->errorCount)->toBe(1);
    expect($errors)->toHaveCount(1);
    expect(Post::sole()->title)->toBe('Valid title');
});

test('columns become importable fields by default', function () {
    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('slug'))
        ->importable();

    $fields = $builder->getImportConfiguration()->getFields();

    expect(array_keys($fields))->toBe(['title', 'slug']);
    expect($fields['title']->getLabel())->toBe('Title');
});

test('columns added after importable still become fields', function () {
    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->importable()
        ->column(TextColumn::make('title', 'Título'))
        ->column(TextColumn::make('slug'));

    $config = $builder->getImportConfiguration();

    expect(array_keys($config->getFields()))->toBe(['title', 'slug']);
    expect($config->findField('title')->getLabel())->toBe('Título');
});

test('a field customized before its column exists still gets the column label', function () {
    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->importable(fn ($config) => $config
            ->field('title', fn ($field) => $field->required())
            ->field('slug', fn ($field) => $field->label('Endereço'))
            ->field('extra'))
        ->column(TextColumn::make('title', 'Título'))
        ->column(TextColumn::make('slug', 'Slug'));

    $fields = $builder->getImportConfiguration()->getFields();

    // Columns first, in their order, then the field no column has.
    expect(array_keys($fields))->toBe(['title', 'slug', 'extra']);
    expect($fields['title']->getLabel())->toBe('Título');
    expect($fields['title']->isRequired())->toBeTrue();
    expect($fields['slug']->getLabel())->toBe('Endereço');
});

test('the default fields are the same objects every time', function () {
    // Looked up once per row and field while importing: built once, not on every lookup.
    $config = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->importable()
        ->getImportConfiguration();

    expect($config->findField('title'))->toBe($config->findField('title'));
});

test('customizing a default field preserves its column label', function () {
    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->column(TextColumn::make('title', 'Post Title'))
        ->importable(fn ($config) => $config->field('title', fn ($field) => $field->required()));

    $field = $builder->getImportConfiguration()->findField('title');

    expect($field->getLabel())->toBe('Post Title');
    expect($field->isRequired())->toBeTrue();
});

test('the primary key column is never offered as an importable field', function () {
    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->column(TextColumn::make('id'))
        ->column(TextColumn::make('title'))
        ->importable();

    expect(array_keys($builder->getImportConfiguration()->getFields()))->toBe(['title']);
});

test('the primary key is excluded even when importable is declared before for', function () {
    $builder = DataTableBuilder::make(name: 'posts')
        ->column(TextColumn::make('id'))
        ->column(TextColumn::make('title'))
        ->importable()
        ->for(Post::class);

    expect(array_keys($builder->getImportConfiguration()->getFields()))->toBe(['title']);
});

dataset('indexesThatAreNoUniqueConstraint', fn () => [
    'no index' => [null],
    'plain index' => [static fn ($table) => $table->index('slug')],
]);

test('fast upsert refuses to run without a matching unique database constraint', function (?\Closure $index) {
    // Fast upsert relies on a real ON CONFLICT/ON DUPLICATE KEY target, and without one the database would
    // silently duplicate rows instead of updating them, so this must be rejected up front instead of
    // importing. A regular (non-unique) index on the column still shows up in getIndexes(), but it does not
    // guarantee uniqueness and cannot back that target either: it must not satisfy the check.
    if ($index instanceof \Closure) {
        Schema::table('posts', $index);
    }

    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->importable(function ($config) {
            $config->field('title');
            $config->field('slug');
            $config->upsert(uniqueBy: ['slug'], fast: true);
        });
    $config = $builder->getImportConfiguration();

    $mapping = new ColumnMapping(
        ['Title' => 'title', 'Slug' => 'slug'],
        array_keys($config->getFields()),
    );

    $reader = new ArrayImportReader(['Title', 'Slug'], [
        ['Title' => 'New Title', 'Slug' => 'new-slug'],
    ]);

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('Upserting ['.Post::class.'] requires a unique database constraint on [slug], but none was found.');

    try {
        (new DataTableImporter)->run($builder, $config, $reader, $mapping);
    } finally {
        // The failure happens before the import loop starts - nothing is persisted.
        expect(Post::count())->toBe(0);
    }
})->with('indexesThatAreNoUniqueConstraint');

test('fast upsert accepts a composite unique constraint in any column order', function () {
    Schema::table('posts', fn ($table) => $table->unique(['is_admin', 'slug']));

    Post::create(['title' => 'Old Title', 'slug' => 'existing-slug', 'is_admin' => false]);

    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->importable(function ($config) {
            $config->field('title');
            $config->field('slug');
            $config->field('is_admin');
            // Declared in the opposite order of the unique index above, to
            // prove the match is order-insensitive.
            $config->upsert(uniqueBy: ['slug', 'is_admin'], fast: true);
        });
    $config = $builder->getImportConfiguration();

    $mapping = new ColumnMapping(
        ['Title' => 'title', 'Slug' => 'slug', 'Is Admin' => 'is_admin'],
        array_keys($config->getFields()),
    );

    $reader = new ArrayImportReader(['Title', 'Slug', 'Is Admin'], [
        ['Title' => 'Updated Title', 'Slug' => 'existing-slug', 'Is Admin' => '0'],
    ]);

    $result = (new DataTableImporter)->run($builder, $config, $reader, $mapping);

    expect($result->created)->toBe(0);
    expect($result->updated)->toBe(1);
    expect($result->errorCount)->toBe(0);
    expect(Post::where('slug', 'existing-slug')->value('title'))->toBe('Updated Title');
});

test('an incomplete upsert key after mapping is reported as a row error instead of a fatal exception', function () {
    $existing = Post::create(['title' => 'Untouched', 'slug' => 'untouched-slug']);

    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->importable(function ($config) {
            $config->field('title');
            // Note: no "slug" field is ever mapped below, so the mapped/cast
            // row never contains a "slug" key even though it's the upsert key.
            $config->upsert(uniqueBy: ['slug']);
        });
    $config = $builder->getImportConfiguration();

    $mapping = new ColumnMapping(
        ['Title' => 'title'],
        array_keys($config->getFields()),
    );

    $reader = new ArrayImportReader(['Title'], [
        ['Title' => 'Some Title'],
    ]);

    $errors = [];
    $result = (new DataTableImporter)->run($builder, $config, $reader, $mapping, onRowError: function ($error) use (&$errors) {
        $errors[] = $error;
    });

    // The import as a whole completes rather than throwing out of run().
    expect($result->created)->toBe(0);
    expect($result->updated)->toBe(0);
    expect($result->errorCount)->toBe(1);

    expect($errors)->toHaveCount(1);
    expect($errors[0]->messages)->toBe(['This row could not be saved: The configured upsert key(s) [slug] were not present in this row after column mapping.']);

    // No unrelated existing row was mutated as a side effect.
    expect($existing->refresh()->title)->toBe('Untouched');
    expect(Post::count())->toBe(1);
});

test('non fast upsert updates existing rows and creates new ones', function () {
    Schema::table('posts', fn ($table) => $table->unique('slug'));

    Post::create(['title' => 'Old Title', 'slug' => 'existing-slug']);

    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->importable(function ($config) {
            $config->field('title');
            $config->field('slug');
            $config->upsert(uniqueBy: ['slug']);
        });
    $config = $builder->getImportConfiguration();

    $mapping = new ColumnMapping(
        ['Title' => 'title', 'Slug' => 'slug'],
        array_keys($config->getFields()),
    );

    $reader = new ArrayImportReader(['Title', 'Slug'], [
        ['Title' => 'Updated Title', 'Slug' => 'existing-slug'],
        ['Title' => 'New Title', 'Slug' => 'new-slug'],
    ]);

    $result = (new DataTableImporter)->run($builder, $config, $reader, $mapping);

    expect($result->created)->toBe(1);
    expect($result->updated)->toBe(1);
    expect($result->errorCount)->toBe(0);

    expect(Post::where('slug', 'existing-slug')->value('title'))->toBe('Updated Title');
    expect(Post::where('slug', 'new-slug')->value('title'))->toBe('New Title');
    expect(Post::count())->toBe(2);
});

dataset('upsertSpeeds', fn () => [
    'slow' => [false],
    'fast' => [true],
]);

test('upsert updates a matching record the table lists', function (bool $fast) {
    if ($fast) {
        Schema::table('posts', fn ($table) => $table->unique('slug'));
    }

    Post::forceCreate(['title' => 'Old', 'slug' => 'shared', 'is_admin' => true]);

    $result = importIntoAdminPosts([['Title' => 'New', 'Slug' => 'shared']], fast: $fast);

    expect($result->updated)->toBe(1);
    expect($result->errorCount)->toBe(0);
    expect(Post::sole()->title)->toBe('New');
})->with('upsertSpeeds');

test('upsert never overwrites a matching record outside the table scope', function (bool $fast) {
    if ($fast) {
        Schema::table('posts', fn ($table) => $table->unique('slug'));
    }

    Post::forceCreate(['title' => 'Someone else', 'slug' => 'shared', 'is_admin' => false]);

    $errors = [];
    $result = importIntoAdminPosts([['Title' => 'Hijacked', 'Slug' => 'shared']], fast: $fast, onRowError: function ($error) use (&$errors) {
        $errors[] = $error;
    });

    expect($result->created + $result->updated)->toBe(0);
    expect($result->errorCount)->toBe(1);
    $this->assertStringContainsString('already exists outside of this data table', $errors[0]->messages[0]);
    expect(Post::sole()->title)->toBe('Someone else');
})->with('upsertSpeeds');

test('upsert lookups are qualified so a joined table query is not ambiguous', function () {
    Schema::create('comments', function ($table) {
        $table->id();
        $table->foreignId('post_id');
        $table->string('slug')->nullable();
    });

    $post = Post::forceCreate(['title' => 'Old', 'slug' => 'shared', 'is_admin' => true]);
    DB::table('comments')->insert(['post_id' => $post->id, 'slug' => 'shared']);

    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::query()->select('posts.*')->join('comments', 'comments.post_id', '=', 'posts.id'))
        ->importable(function ($config) {
            $config->field('title');
            $config->field('slug');
            $config->upsert(uniqueBy: ['slug']);
        });
    $config = $builder->getImportConfiguration();
    $mapping = new ColumnMapping(['Title' => 'title', 'Slug' => 'slug'], array_keys($config->getFields()));
    $reader = new ArrayImportReader(['Title', 'Slug'], [['Title' => 'New', 'Slug' => 'shared']]);

    $result = (new DataTableImporter)->run($builder, $config, $reader, $mapping);

    expect($result->updated)->toBe(1);
    expect($post->fresh()->title)->toBe('New');
});

test('fill using puts the scope on created records even when it is not fillable', function () {
    $result = importIntoAdminPosts([['Title' => 'Created', 'Slug' => 'created']], fill: fn (array $row) => [...$row, 'is_admin' => true]);

    expect($result->created)->toBe(1);
    expect((bool) Post::sole()->is_admin)->toBeTrue();
});

test('fill using applies to create only imports too', function () {
    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->importable(fn ($config) => $config->field('title')->fillUsing(fn (array $row) => [...$row, 'slug' => 'from-fill', 'is_admin' => true]));
    $config = $builder->getImportConfiguration();
    $mapping = new ColumnMapping(['Title' => 'title'], array_keys($config->getFields()));
    $reader = new ArrayImportReader(['Title'], [['Title' => 'Hello']]);

    (new DataTableImporter)->run($builder, $config, $reader, $mapping);

    $post = Post::sole();
    expect($post->slug)->toBe('from-fill');
    expect((bool) $post->is_admin)->toBeTrue();
});

test('fill using can supply part of the upsert key', function () {
    Post::forceCreate(['title' => 'Old', 'slug' => 'shared', 'is_admin' => true]);

    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::query()->where('is_admin', true))
        ->importable(function ($config) {
            $config->field('title');
            $config->field('slug');
            $config->upsert(uniqueBy: ['slug', 'is_admin']);
            $config->fillUsing(fn (array $row) => [...$row, 'is_admin' => true]);
        });
    $config = $builder->getImportConfiguration();
    $mapping = new ColumnMapping(['Title' => 'title', 'Slug' => 'slug'], array_keys($config->getFields()));
    $reader = new ArrayImportReader(['Title', 'Slug'], [['Title' => 'New', 'Slug' => 'shared']]);

    $result = (new DataTableImporter)->run($builder, $config, $reader, $mapping);

    expect($result->updated)->toBe(1);
    expect(Post::sole()->title)->toBe('New');
});

test('on chunk processed is invoked once per chunk with the running result', function () {
    $builder = importerBuilder();
    $config = $builder->getImportConfiguration();
    $config->chunkSize(1);

    $mapping = new ColumnMapping(['Name' => 'title'], array_keys($config->getFields()));
    $reader = new ArrayImportReader(['Name'], [
        ['Name' => 'First'],
        ['Name' => 'Second'],
    ]);

    $chunkResults = [];
    $result = (new DataTableImporter)->run($builder, $config, $reader, $mapping, onChunkProcessed: function ($chunkResult) use (&$chunkResults) {
        $chunkResults[] = $chunkResult;
    });

    expect($chunkResults)->toHaveCount(2);
    expect($chunkResults[0]->created)->toBe(1);
    expect($chunkResults[1]->created)->toBe(2);
    expect($chunkResults[1]->created)->toBe($result->created);
});

test('rows keyed by their place in the file are reported by it in file order', function () {
    $builder = importerBuilder(fn ($field) => $field->required());
    $config = $builder->getImportConfiguration();
    $reader = ArrayImportReader::keyed(['Name'], [7 => ['Name' => ''], 9 => ['Name' => 'Fine'], 'More!2' => ['Name' => '']]);

    $rows = [];
    (new DataTableImporter)->run($builder, $config, $reader, new ColumnMapping(['Name' => 'title'], array_keys($config->getFields())), onRowError: function ($error) use (&$rows): void {
        $rows[] = $error->rowNumber;
    });

    expect($rows)->toBe([7, 'More!2']);
});

test('a slow upsert only updates the update columns', function () {
    $post = Post::create(['title' => 'Old title', 'slug' => 'hello']);

    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->importable(fn ($config) => $config->field('title')->field('slug')->upsert(uniqueBy: ['slug'], updateColumns: ['slug']));
    $config = $builder->getImportConfiguration();

    $mapping = new ColumnMapping(['Name' => 'title', 'Slug' => 'slug'], array_keys($config->getFields()));
    $reader = new ArrayImportReader(['Name', 'Slug'], [['Name' => 'New title', 'Slug' => 'hello']]);

    $result = (new DataTableImporter)->run($builder, $config, $reader, $mapping);

    expect($result->updated)->toBe(1);
    expect($post->fresh()->title)->toBe('Old title');
});

test('an expected row rejection does not spend the error report', function () {
    Exceptions::fake();

    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->importable(fn ($config) => $config
            ->field('title', fn ($field) => $field->castUsing(fn ($value) => $value === 'NULL' ? null : $value))
            ->upsert(uniqueBy: ['id']));
    $config = $builder->getImportConfiguration();

    $mapping = new ColumnMapping(['Id' => 'id', 'Name' => 'title'], array_keys($config->getFields()));
    $reader = new ArrayImportReader(['Id', 'Name'], [
        ['Id' => '999', 'Name' => 'Unknown id'],
        ['Id' => '', 'Name' => 'NULL'],
    ]);

    $result = (new DataTableImporter)->run($builder, $config, $reader, $mapping);

    expect($result->errorCount)->toBe(2);
    Exceptions::assertNotReported(ImportRowRejectedException::class);
    Exceptions::assertReported(QueryException::class);
});

test('rows of sheets are reported in the order of the file not of their names', function () {
    $builder = importerBuilder(fn ($field) => $field->required());
    $config = $builder->getImportConfiguration();
    $reader = ArrayImportReader::keyed(['Name'], ['Zeta!2' => ['Name' => ''], 'Alpha!2' => ['Name' => '']]);

    $rows = [];
    (new DataTableImporter)->run($builder, $config, $reader, new ColumnMapping(['Name' => 'title'], array_keys($config->getFields())), onRowError: function ($error) use (&$rows): void {
        $rows[] = $error->rowNumber;
    });

    expect($rows)->toBe(['Zeta!2', 'Alpha!2']);
});

test('upsert finds the record of a joined table query without its own select', function () {
    Schema::create('comments', function ($table) {
        $table->id();
        $table->foreignId('post_id');
    });

    // A comment of another post comes first, so the ids of the comments and of the posts differ.
    DB::table('comments')->insert(['post_id' => 999]);
    $post = Post::forceCreate(['title' => 'Old', 'slug' => 'shared']);
    DB::table('comments')->insert(['post_id' => $post->id]);

    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::query()->join('comments', 'comments.post_id', '=', 'posts.id'))
        ->importable(fn ($config) => $config->field('title')->field('slug')->upsert(uniqueBy: ['slug']));
    $config = $builder->getImportConfiguration();
    $mapping = new ColumnMapping(['Title' => 'title', 'Slug' => 'slug'], array_keys($config->getFields()));
    $reader = new ArrayImportReader(['Title', 'Slug'], [['Title' => 'New', 'Slug' => 'shared']]);

    $result = (new DataTableImporter)->run($builder, $config, $reader, $mapping);

    expect([$result->updated, $result->errorCount])->toBe([1, 0]);
    expect($post->fresh()->title)->toBe('New');
});

test('a slow upsert leaves out what fill using forces outside the update columns', function () {
    $post = Post::create(['title' => 'Old', 'slug' => 'hello']);

    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->importable(fn ($config) => $config->field('title')->field('slug')
            ->upsert(uniqueBy: ['slug'], updateColumns: ['title'])
            ->fillUsing(fn (array $row) => [...$row, 'is_admin' => true]));
    $config = $builder->getImportConfiguration();
    $mapping = new ColumnMapping(['Title' => 'title', 'Slug' => 'slug'], array_keys($config->getFields()));
    $reader = new ArrayImportReader(['Title', 'Slug'], [['Title' => 'New', 'Slug' => 'hello']]);

    $result = (new DataTableImporter)->run($builder, $config, $reader, $mapping);

    expect($result->updated)->toBe(1);
    expect($post->fresh()->title)->toBe('New');
    expect((bool) $post->fresh()->is_admin)->toBeFalse();
});

test('what fill using forces is not mass assigned when discarding attributes is prevented', function () {
    Model::preventSilentlyDiscardingAttributes(true);

    try {
        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->importable(fn ($config) => $config->field('title')->fillUsing(fn (array $row) => [...$row, 'is_admin' => true]));
        $config = $builder->getImportConfiguration();
        $mapping = new ColumnMapping(['Title' => 'title'], array_keys($config->getFields()));
        $reader = new ArrayImportReader(['Title'], [['Title' => 'Hello']]);

        $result = (new DataTableImporter)->run($builder, $config, $reader, $mapping);

        expect([$result->created, $result->errorCount])->toBe([1, 0]);
        expect((bool) Post::sole()->is_admin)->toBeTrue();
    } finally {
        Model::preventSilentlyDiscardingAttributes(false);
    }
});

test('a reused importer reports the first save failure of every run', function () {
    Exceptions::fake();
    Schema::table('posts', fn ($table) => $table->unique('slug'));
    Post::create(['title' => 'Taken', 'slug' => 'taken']);

    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->importable(fn ($config) => $config->field('title')->field('slug'));
    $config = $builder->getImportConfiguration();
    $mapping = new ColumnMapping(['Title' => 'title', 'Slug' => 'slug'], array_keys($config->getFields()));
    $rows = [['Title' => 'A', 'Slug' => 'taken'], ['Title' => 'B', 'Slug' => 'taken']];
    $importer = new DataTableImporter;

    $importer->run($builder, $config, new ArrayImportReader(['Title', 'Slug'], $rows), $mapping);
    $importer->run($builder, $config, new ArrayImportReader(['Title', 'Slug'], $rows), $mapping);

    // One report per run, not per failed row, and not only for the first run.
    Exceptions::assertReportedCount(2);
});

test('a reused importer casts with the fields of the configuration it runs', function () {
    $upper = importerBuilder(fn ($field) => $field->castUsing(fn ($value) => strtoupper($value)));
    $plain = importerBuilder();
    $importer = new DataTableImporter;

    foreach ([[$upper, 'first'], [$plain, 'second']] as [$builder, $title]) {
        $config = $builder->getImportConfiguration();
        $mapping = new ColumnMapping(['Title' => 'title'], array_keys($config->getFields()));

        $importer->run($builder, $config, new ArrayImportReader(['Title'], [['Title' => $title]]), $mapping);
    }

    expect(Post::orderBy('id')->pluck('title')->all())->toBe(['FIRST', 'second']);
});

/**
 * Imports into a table that only lists admin posts, upserting by slug.
 */
function importIntoAdminPosts(array $rows, bool $fast = false, ?\Closure $fill = null, ?\Closure $onRowError = null): ImportResult
{
    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::query()->where('is_admin', true))
        ->importable(function ($config) use ($fast, $fill) {
            $config->field('title');
            $config->field('slug');
            $config->upsert(uniqueBy: ['slug'], fast: $fast);

            if ($fill instanceof \Closure) {
                $config->fillUsing($fill);
            }
        });
    $config = $builder->getImportConfiguration();
    $mapping = new ColumnMapping(['Title' => 'title', 'Slug' => 'slug'], array_keys($config->getFields()));
    $reader = new ArrayImportReader(['Title', 'Slug'], $rows);

    return (new DataTableImporter)->run($builder, $config, $reader, $mapping, onRowError: $onRowError);
}

function importerBuilder(?\Closure $fieldCallback = null): DataTableBuilder
{
    return DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->importable(function ($config) use ($fieldCallback) {
            $config->field('title', $fieldCallback);
        });
}
