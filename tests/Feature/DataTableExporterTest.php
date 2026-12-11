<?php

namespace Datalogix\DataTable\Tests\Feature;

use Closure;
use Datalogix\DataTable\Columns\NumberColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Export\DataTableExporter;
use Datalogix\DataTable\Export\Writers\CsvExportWriter;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\SpyExportWriter;
use Datalogix\DataTable\Tests\Support\OverrideFlags;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use League\Csv\Reader;
use League\Csv\Writer;
use LogicException;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use RuntimeException;

uses(TestCase::class);

test('it produces a header only file when the result set is empty', function () {
    $rows = export(exporterBuilder(), columns: null);

    expect($rows)->toHaveCount(1);
    expect($rows[0])->toBe(['Title', 'Slug']);
});

test('an export using closure returning an array is imploded before sanitization', function () {
    Post::create(['title' => 'First post', 'slug' => 'first-post']);

    $builder = DataTableBuilder::make(name: 'posts', key: 'posts')
        ->for(Post::class)
        ->column(TextColumn::make('title')->exportUsing(fn (mixed $value, mixed $row) => ['a', 'b', 'c']))
        ->exportable();

    $rows = export($builder, columns: ['title']);

    expect($rows[1])->toBe(['a, b, c']);
});

test('the writer is still closed when writing a row throws', function () {
    Post::create(['title' => 'Boom']);

    $writer = new SpyExportWriter(new RuntimeException('boom'));
    $builder = exporterBuilder();

    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage('boom');

    try {
        (new DataTableExporter)->run(
            builder: $builder,
            config: $builder->getExportConfiguration(),
            writer: $writer,
        );
    } finally {
        expect($writer->opened)->toBeTrue();
        expect($writer->headers)->toBe(['Title', 'Slug']);
        expect($writer->closed)->toBeTrue();
    }
});

test('it exports no columns when the user explicitly deselects all of them', function () {
    Post::create(['title' => 'First post']);

    $content = exportRawContent(exporterBuilder(), columns: []);

    $this->assertStringNotContainsString('Title', $content);
    $this->assertStringNotContainsString('First post', $content);
});

test('it exports only the selected columns', function () {
    Post::create(['title' => 'First post', 'slug' => 'first-post']);

    $rows = export(exporterBuilder(), columns: ['title']);

    expect($rows[0])->toBe(['Title']);
    expect($rows[1])->toBe(['First post']);
});

test('it exports only the selected records', function () {
    $post = Post::create(['title' => 'Chunked post', 'slug' => 'chunked-post']);

    $rows = export(exporterBuilder(), columns: ['title'], recordKeys: [$post->id]);

    expect($rows[0])->toBe(['Title']);
    expect($rows[1])->toBe(['Chunked post']);
});

test('it exports rows in the order the table sorts them across chunks', function () {
    foreach (['Banana', 'Apple', 'Elderberry', 'Cherry', 'Date'] as $title) {
        Post::create(['title' => $title]);
    }

    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->column(TextColumn::make('title')->sortable())
        ->exportable(fn ($config) => $config->chunkSize(2));

    $rows = export($builder, columns: null, state: DataTableState::fromArray(['sorts' => ['title' => 'desc']]));

    expect(array_column(array_slice($rows, 1), 0))->toBe(['Elderberry', 'Date', 'Cherry', 'Banana', 'Apple']);
});

test('it exports selected rows in the order the table sorts them', function () {
    $ids = [];

    foreach (['Banana', 'Apple', 'Cherry'] as $title) {
        $ids[] = Post::create(['title' => $title])->getKey();
    }

    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->column(TextColumn::make('title')->sortable())
        ->exportable();

    $rows = export($builder, columns: null, recordKeys: $ids, state: DataTableState::fromArray(['sorts' => ['title' => 'asc']]));

    expect(array_column(array_slice($rows, 1), 0))->toBe(['Apple', 'Banana', 'Cherry']);
});

test('a table without any sort still exports every row once', function () {
    foreach (range(1, 5) as $i) {
        Post::create(['title' => "Post {$i}"]);
    }

    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->stableSort(false)
        ->exportable(fn ($config) => $config->chunkSize(2));

    $rows = export($builder, columns: null);

    expect(array_column(array_slice($rows, 1), 0))->toBe(['Post 1', 'Post 2', 'Post 3', 'Post 4', 'Post 5']);
});

test('a table sorted by its primary key alone is read after the last key, not by offset', function () {
    foreach (range(1, 5) as $i) {
        Post::create(['title' => "Post {$i}"]);
    }

    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->column(TextColumn::make('id')->sortable())
        ->column(TextColumn::make('title'))
        ->exportable(fn ($config) => $config->chunkSize(2));

    $ascending = exportQueries(fn () => export($builder, columns: ['title']));
    $descending = exportQueries(fn () => export($builder, columns: ['title'], state: DataTableState::fromArray(['sorts' => ['id' => 'desc']])));

    expect(array_column(array_slice($ascending['result'], 1), 0))->toBe(['Post 1', 'Post 2', 'Post 3', 'Post 4', 'Post 5'])
        ->and(array_column(array_slice($descending['result'], 1), 0))->toBe(['Post 5', 'Post 4', 'Post 3', 'Post 2', 'Post 1'])
        ->and(implode(' ', $ascending['sql']))->not->toContain('offset')
        ->and($ascending['sql'][1])->toContain('"posts"."id" > ?')
        ->and(implode(' ', $descending['sql']))->not->toContain('offset')
        ->and($descending['sql'][1])->toContain('"posts"."id" < ?');
});

test('a table sorted by another column is still read by offset', function () {
    Post::create(['title' => 'Banana']);
    Post::create(['title' => 'Apple']);

    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->column(TextColumn::make('title')->sortable())
        ->exportable(fn ($config) => $config->chunkSize(1));

    $export = exportQueries(fn () => export($builder, columns: null, state: DataTableState::fromArray(['sorts' => ['title' => 'asc']])));

    expect(array_column(array_slice($export['result'], 1), 0))->toBe(['Apple', 'Banana'])
        ->and($export['sql'][1])->toContain('offset 1');
});

test('a query with a join or without the key selected is read by offset, every row once', function (Closure $modify, array $expected) {
    foreach (range(1, 5) as $i) {
        Post::create(['title' => "Post {$i}", 'slug' => "s{$i}"]);
    }

    Schema::create('stats', function ($table) {
        $table->id();
        $table->foreignId('post_id');
    });

    foreach ([5, 4, 3, 2, 1, 1] as $postId) {
        DB::table('stats')->insert(['post_id' => $postId]);
    }

    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->modifyQueryUsing($modify)
        ->exportable(fn ($config) => $config->chunkSize(2));

    $export = exportQueries(fn () => export($builder, columns: null));

    expect(array_column(array_slice($export['result'], 1), 0))->toBe($expected)
        ->and(implode(' ', $export['sql']))->toContain('offset');
})->with([
    'a join' => [fn ($query) => $query->join('stats', 'stats.post_id', '=', 'posts.id'), ['Post 1', 'Post 1', 'Post 2', 'Post 3', 'Post 4', 'Post 5']],
    'no key selected' => [fn ($query) => $query->select('title'), ['Post 1', 'Post 2', 'Post 3', 'Post 4', 'Post 5']],
]);

test('a query selecting the key by name, or every column of its table, is still read after the last key', function (Closure $modify) {
    $this->createPosts(3);

    $builder = DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->modifyQueryUsing($modify)
        ->exportable(fn ($config) => $config->chunkSize(2));

    $export = exportQueries(fn () => export($builder, columns: null));

    expect(array_column(array_slice($export['result'], 1), 0))->toBe(['Post 1', 'Post 2', 'Post 3'])
        ->and(implode(' ', $export['sql']))->not->toContain('offset');
})->with([
    'the key' => [fn ($query) => $query->select('id', 'title')],
    'the table' => [fn ($query) => $query->select('posts.*')],
]);

test('a number with fifteen significant digits is written whole', function () {
    config(['datatable.export.csv.bom' => false, 'datatable.export.csv.delimiter' => ',']);

    Post::create(['title' => 'First post']);

    $builder = DataTableBuilder::make(name: 'posts', key: 'posts')
        ->for(Post::class)
        ->column(NumberColumn::make('amount', 'Amount')->exportUsing(fn (): float => (float) '123456789012.345'))
        ->exportable();

    // A known setting other than the one the export writes with, whatever earlier tests left.
    $precision = ini_set('precision', '12');

    try {
        expect(export($builder, columns: null)[1][0])->toBe('123456789012.345');
        expect(ini_get('precision'))->toBe('12');
    } finally {
        ini_set('precision', $precision);
    }
});

test('a table cannot be made exportable without any writer package', function () {
    OverrideFlags::$unavailableClasses = [Writer::class, XlsxWriter::class];

    try {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Exporting DataTable data requires at least one of the following packages');

        DataTableBuilder::make(name: 'posts')->for(Post::class)->exportable();
    } finally {
        OverrideFlags::$unavailableClasses = [];
    }
});

function exporterBuilder(): DataTableBuilder
{
    return DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('slug'))
        ->exportable();
}

function export(DataTableBuilder $builder, ?array $columns, ?array $recordKeys = null, ?DataTableState $state = null): array
{
    $path = runExport($builder, $columns, $recordKeys, $state);

    $reader = Reader::from($path, 'r');
    $rows = iterator_to_array($reader, false);

    @unlink($path);

    return $rows;
}

/**
 * @return array{result: mixed, sql: list<string>}
 */
function exportQueries(Closure $callback): array
{
    $sql = [];
    DB::listen(function ($query) use (&$sql) {
        $sql[] = $query->sql;
    });

    $result = $callback();

    return ['result' => $result, 'sql' => $sql];
}

function exportRawContent(DataTableBuilder $builder, ?array $columns, ?array $recordKeys = null): string
{
    $path = runExport($builder, $columns, $recordKeys);
    $content = file_get_contents($path);

    @unlink($path);

    return $content;
}

function runExport(DataTableBuilder $builder, ?array $columns, ?array $recordKeys, ?DataTableState $state = null): string
{
    $path = tempnam(sys_get_temp_dir(), 'datatable-export-test-');

    (new DataTableExporter)->run(
        builder: $builder,
        config: $builder->getExportConfiguration(),
        writer: new CsvExportWriter($path),
        state: $state,
        recordKeys: $recordKeys,
        columns: $columns,
    );

    return $path;
}
