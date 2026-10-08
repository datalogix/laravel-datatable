<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Import\ColumnMapping;
use Datalogix\DataTable\Import\DataTableImporter;
use Datalogix\DataTable\Import\ImportResult;
use Datalogix\DataTable\Import\Readers\ImportReader;
use Datalogix\DataTable\Tests\Fixtures\ArrayImportReader;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Generator;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class DataTableImporterTransactionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // A database-level failure for the rows that repeat a slug, not a validation error.
        Schema::table('posts', fn ($table) => $table->unique('slug'));
    }

    public function test_each_chunk_is_a_transaction_and_each_row_a_savepoint_in_it(): void
    {
        $transactions = 0;
        Event::listen(TransactionBeginning::class, function () use (&$transactions) {
            $transactions++;
        });

        $this->import([['Title' => 'A', 'Slug' => 'a'], ['Title' => 'B', 'Slug' => 'b'], ['Title' => 'C', 'Slug' => 'c']], chunkSize: 2);

        // 2 chunks + 3 rows.
        $this->assertSame(5, $transactions);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_a_row_failing_in_the_database_only_undoes_itself(): void
    {
        $errors = [];

        $result = $this->import([
            ['Title' => 'First', 'Slug' => 'same'],
            ['Title' => 'Duplicate', 'Slug' => 'same'],
            ['Title' => 'After', 'Slug' => 'after'],
        ], onRowError: function ($error) use (&$errors) {
            $errors[] = $error->rowNumber;
        });

        $this->assertSame(2, $result->created);
        $this->assertSame(1, $result->errorCount);
        $this->assertSame([3], $errors);
        $this->assertSame(['First', 'After'], Post::orderBy('id')->pluck('title')->all());
    }

    public function test_an_atomic_import_without_errors_is_committed(): void
    {
        $result = $this->import([['Title' => 'A', 'Slug' => 'a'], ['Title' => 'B', 'Slug' => 'b']], atomic: true);

        $this->assertFalse($result->rolledBack);
        $this->assertSame(2, $result->created);
        $this->assertSame(2, Post::count());
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_an_atomic_import_with_an_error_undoes_every_row_but_still_reports_all_of_them(): void
    {
        $errors = [];

        $result = $this->import([
            ['Title' => 'A', 'Slug' => 'a'],
            ['Title' => '', 'Slug' => 'invalid'],
            ['Title' => 'C', 'Slug' => 'c'],
            ['Title' => 'Duplicate', 'Slug' => 'a'],
        ], atomic: true, chunkSize: 2, onRowError: function ($error) use (&$errors) {
            $errors[] = $error->rowNumber;
        });

        $this->assertTrue($result->rolledBack);
        $this->assertSame(4, $result->processed);
        $this->assertSame(0, $result->created);
        $this->assertSame(0, $result->updated);
        $this->assertSame(2, $result->errorCount);
        $this->assertSame([3, 5], $errors);
        $this->assertSame(0, Post::count());
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_an_atomic_import_that_throws_is_rolled_back_and_rethrown(): void
    {
        $builder = $this->builder(atomic: true);
        $config = $builder->importConfiguration()->chunkSize(1);
        $reader = new class implements ImportReader
        {
            public function header(): array
            {
                return ['Title', 'Slug'];
            }

            public function chunks(int $size): Generator
            {
                yield [['Title' => 'A', 'Slug' => 'a']];

                throw new RuntimeException('The file broke halfway.');
            }
        };

        try {
            (new DataTableImporter)->run($builder, $config, $reader, $this->mapping($config));
            $this->fail('The exception should have been rethrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('The file broke halfway.', $exception->getMessage());
        }

        $this->assertSame(0, Post::count());
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_rolled_back_keeps_the_processed_and_error_counts_only(): void
    {
        $result = (new ImportResult(processed: 5, created: 3, updated: 1, errorCount: 1))->rolledBack();

        $this->assertSame([5, 0, 0, 1, true], [$result->processed, $result->created, $result->updated, $result->errorCount, $result->rolledBack]);
    }

    protected function import(array $rows, bool $atomic = false, int $chunkSize = 200, ?\Closure $onRowError = null): ImportResult
    {
        $builder = $this->builder($atomic);
        $config = $builder->importConfiguration()->chunkSize($chunkSize);

        return (new DataTableImporter)->run($builder, $config, new ArrayImportReader(['Title', 'Slug'], $rows), $this->mapping($config), onRowError: $onRowError);
    }

    protected function builder(bool $atomic): DataTableBuilder
    {
        return DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->importable(function ($config) use ($atomic) {
                $config->field('title', fn ($field) => $field->required());
                $config->field('slug');
                $config->atomic($atomic);
            });
    }

    protected function mapping($config): ColumnMapping
    {
        return new ColumnMapping(['Title' => 'title', 'Slug' => 'slug'], array_keys($config->fields()));
    }
}
