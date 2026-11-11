<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\NumberColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Export\DataTableExporter;
use Datalogix\DataTable\Export\Writers\CsvExportWriter;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\SpyExportWriter;
use Datalogix\DataTable\Tests\TestCase;
use League\Csv\Reader;
use RuntimeException;

class DataTableExporterTest extends TestCase
{
    public function test_it_exports_all_columns_when_none_are_selected(): void
    {
        Post::create(['title' => 'First post']);

        $rows = $this->export($this->builder(), columns: null);

        $this->assertSame(['Title', 'Slug'], $rows[0]);
    }

    public function test_it_produces_a_header_only_file_when_the_result_set_is_empty(): void
    {
        $rows = $this->export($this->builder(), columns: null);

        $this->assertCount(1, $rows);
        $this->assertSame(['Title', 'Slug'], $rows[0]);
    }

    public function test_an_export_using_closure_returning_an_array_is_imploded_before_sanitization(): void
    {
        Post::create(['title' => 'First post', 'slug' => 'first-post']);

        $builder = DataTableBuilder::make(name: 'posts', key: 'posts')
            ->for(Post::class)
            ->column(TextColumn::make('title')->exportUsing(fn (mixed $value, mixed $row) => ['a', 'b', 'c']))
            ->exportable();

        $rows = $this->export($builder, columns: ['title']);

        $this->assertSame(['a, b, c'], $rows[1]);
    }

    public function test_the_writer_is_still_closed_when_writing_a_row_throws(): void
    {
        Post::create(['title' => 'Boom']);

        $writer = new SpyExportWriter(new RuntimeException('boom'));
        $builder = $this->builder();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('boom');

        try {
            (new DataTableExporter)->run(
                builder: $builder,
                config: $builder->exportConfiguration(),
                writer: $writer,
                columns: null,
            );
        } finally {
            $this->assertTrue($writer->opened);
            $this->assertTrue($writer->closed);
        }
    }

    public function test_it_exports_no_columns_when_the_user_explicitly_deselects_all_of_them(): void
    {
        Post::create(['title' => 'First post']);

        $content = $this->exportRawContent($this->builder(), columns: []);

        $this->assertStringNotContainsString('Title', $content);
        $this->assertStringNotContainsString('First post', $content);
    }

    public function test_it_exports_only_the_selected_columns(): void
    {
        Post::create(['title' => 'First post', 'slug' => 'first-post']);

        $rows = $this->export($this->builder(), columns: ['title']);

        $this->assertSame(['Title'], $rows[0]);
        $this->assertSame(['First post'], $rows[1]);
    }

    public function test_it_streams_selected_records_in_chunks_instead_of_loading_them_all_at_once(): void
    {
        $post = Post::create(['title' => 'Chunked post', 'slug' => 'chunked-post']);

        $rows = $this->export($this->builder(), columns: ['title'], recordKeys: [$post->id]);

        $this->assertSame(['Title'], $rows[0]);
        $this->assertSame(['Chunked post'], $rows[1]);
    }

    public function test_it_exports_rows_in_the_order_the_table_sorts_them_across_chunks(): void
    {
        foreach (['Banana', 'Apple', 'Elderberry', 'Cherry', 'Date'] as $title) {
            Post::create(['title' => $title]);
        }

        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->column(TextColumn::make('title')->sortable())
            ->exportable(fn ($config) => $config->chunkSize(2));

        $rows = $this->export($builder, columns: null, state: DataTableState::fromArray(['sorts' => ['title' => 'desc']]));

        $this->assertSame(['Elderberry', 'Date', 'Cherry', 'Banana', 'Apple'], array_column(array_slice($rows, 1), 0));
    }

    public function test_it_exports_selected_rows_in_the_order_the_table_sorts_them(): void
    {
        $ids = [];

        foreach (['Banana', 'Apple', 'Cherry'] as $title) {
            $ids[] = Post::create(['title' => $title])->getKey();
        }

        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->column(TextColumn::make('title')->sortable())
            ->exportable();

        $rows = $this->export($builder, columns: null, recordKeys: $ids, state: DataTableState::fromArray(['sorts' => ['title' => 'asc']]));

        $this->assertSame(['Apple', 'Banana', 'Cherry'], array_column(array_slice($rows, 1), 0));
    }

    public function test_a_table_without_any_sort_still_exports_every_row_once(): void
    {
        foreach (range(1, 5) as $i) {
            Post::create(['title' => "Post {$i}"]);
        }

        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->stableSort(false)
            ->exportable(fn ($config) => $config->chunkSize(2));

        $rows = $this->export($builder, columns: null);

        $this->assertSame(['Post 1', 'Post 2', 'Post 3', 'Post 4', 'Post 5'], array_column(array_slice($rows, 1), 0));
    }

    public function test_a_number_with_fifteen_significant_digits_is_written_whole(): void
    {
        config(['datatable.export.csv.bom' => false, 'datatable.export.csv.delimiter' => ',']);

        Post::create(['title' => 'First post']);

        $builder = DataTableBuilder::make(name: 'posts', key: 'posts')
            ->for(Post::class)
            ->column(NumberColumn::make('amount', 'Amount')->exportUsing(fn (): float => (float) '123456789012.345'))
            ->exportable();

        $precision = ini_get('precision');

        $this->assertSame('123456789012.345', $this->export($builder, columns: null)[1][0]);
        $this->assertSame($precision, ini_get('precision'));
    }

    protected function builder(): DataTableBuilder
    {
        return DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'))
            ->exportable();
    }

    protected function export(DataTableBuilder $builder, ?array $columns, ?array $recordKeys = null, ?DataTableState $state = null): array
    {
        $path = $this->runExport($builder, $columns, $recordKeys, $state);

        $reader = Reader::from($path, 'r');
        $rows = iterator_to_array($reader, false);

        @unlink($path);

        return $rows;
    }

    protected function exportRawContent(DataTableBuilder $builder, ?array $columns, ?array $recordKeys = null): string
    {
        $path = $this->runExport($builder, $columns, $recordKeys);
        $content = file_get_contents($path);

        @unlink($path);

        return $content;
    }

    protected function runExport(DataTableBuilder $builder, ?array $columns, ?array $recordKeys, ?DataTableState $state = null): string
    {
        $path = tempnam(sys_get_temp_dir(), 'datatable-export-test-');

        (new DataTableExporter)->run(
            builder: $builder,
            config: $builder->exportConfiguration(),
            writer: new CsvExportWriter($path),
            state: $state,
            recordKeys: $recordKeys,
            columns: $columns,
        );

        return $path;
    }
}
