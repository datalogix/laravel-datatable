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

uses(TestCase::class);

beforeEach(function () {
    // A database-level failure for the rows that repeat a slug, not a validation error.
    Schema::table('posts', fn ($table) => $table->unique('slug'));
});

test('each chunk is a transaction and each row a savepoint in it', function () {
    $transactions = 0;
    Event::listen(TransactionBeginning::class, function () use (&$transactions) {
        $transactions++;
    });

    importerTransactionImport([['Title' => 'A', 'Slug' => 'a'], ['Title' => 'B', 'Slug' => 'b'], ['Title' => 'C', 'Slug' => 'c']], chunkSize: 2);

    // 2 chunks + 3 rows.
    expect($transactions)->toBe(5);
    expect(DB::transactionLevel())->toBe(0);
});

test('a row failing in the database only undoes itself', function () {
    $errors = [];

    $result = importerTransactionImport([
        ['Title' => 'First', 'Slug' => 'same'],
        ['Title' => 'Duplicate', 'Slug' => 'same'],
        ['Title' => 'After', 'Slug' => 'after'],
    ], onRowError: function ($error) use (&$errors) {
        $errors[] = $error->rowNumber;
    });

    expect($result->created)->toBe(2);
    expect($result->errorCount)->toBe(1);
    expect($errors)->toBe([3]);
    expect(Post::orderBy('id')->pluck('title')->all())->toBe(['First', 'After']);
});

test('an atomic import without errors is committed', function () {
    $result = importerTransactionImport([['Title' => 'A', 'Slug' => 'a'], ['Title' => 'B', 'Slug' => 'b']], atomic: true);

    expect($result->rolledBack)->toBeFalse();
    expect($result->created)->toBe(2);
    expect(Post::count())->toBe(2);
    expect(DB::transactionLevel())->toBe(0);
});

test('an atomic import with an error undoes every row but still reports all of them', function () {
    $errors = [];

    $result = importerTransactionImport([
        ['Title' => 'A', 'Slug' => 'a'],
        ['Title' => '', 'Slug' => 'invalid'],
        ['Title' => 'C', 'Slug' => 'c'],
        ['Title' => 'Duplicate', 'Slug' => 'a'],
    ], atomic: true, chunkSize: 2, onRowError: function ($error) use (&$errors) {
        $errors[] = $error->rowNumber;
    });

    expect($result->rolledBack)->toBeTrue();
    expect($result->processed)->toBe(4);
    expect($result->created)->toBe(0);
    expect($result->updated)->toBe(0);
    expect($result->errorCount)->toBe(2);
    expect($errors)->toBe([3, 5]);
    expect(Post::count())->toBe(0);
    expect(DB::transactionLevel())->toBe(0);
});

test('an atomic import that throws is rolled back and rethrown', function () {
    $builder = importerTransactionBuilder(atomic: true);
    $config = $builder->getImportConfiguration()->chunkSize(1);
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
        (new DataTableImporter)->run($builder, $config, $reader, mapping($config));
        $this->fail('The exception should have been rethrown.');
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('The file broke halfway.');
    }

    expect(Post::count())->toBe(0);
    expect(DB::transactionLevel())->toBe(0);
});

function importerTransactionImport(array $rows, bool $atomic = false, int $chunkSize = 200, ?\Closure $onRowError = null): ImportResult
{
    $builder = importerTransactionBuilder($atomic);
    $config = $builder->getImportConfiguration()->chunkSize($chunkSize);

    return (new DataTableImporter)->run($builder, $config, new ArrayImportReader(['Title', 'Slug'], $rows), mapping($config), onRowError: $onRowError);
}

function importerTransactionBuilder(bool $atomic): DataTableBuilder
{
    return DataTableBuilder::make(name: 'posts')
        ->for(Post::class)
        ->importable(function ($config) use ($atomic) {
            $config->field('title', fn ($field) => $field->required());
            $config->field('slug');
            $config->atomic($atomic);
        });
}

function mapping($config): ColumnMapping
{
    return new ColumnMapping(['Title' => 'title', 'Slug' => 'slug'], array_keys($config->getFields()));
}
