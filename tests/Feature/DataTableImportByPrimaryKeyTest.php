<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Import\ColumnMapping;
use Datalogix\DataTable\Import\DataTableImporter;
use Datalogix\DataTable\Import\ImportResult;
use Datalogix\DataTable\Import\ImportRowError;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Tests\Fixtures\ArrayImportReader;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Livewire\Component;
use Livewire\Livewire;

uses(TestCase::class);

test('the primary key is only a field when rows are matched by it', function () {
    expect(array_keys(importByPrimaryKeyBuilder()->importable()->getImportConfiguration()->getFields()))->toBe(['title']);
    expect(array_keys(importByPrimaryKeyBuilder()->importable(fn ($config) => $config->upsert(['id']))->getImportConfiguration()->getFields()))->toBe(['title', 'id']);
});

test('rows update the records of their id and rows without one are created', function () {
    $first = Post::create(['title' => 'First']);
    $second = Post::create(['title' => 'Second']);

    $result = importByPrimaryKeyImport([
        ['ID' => (string) $second->id, 'Title' => 'Second, edited'],
        ['ID' => '', 'Title' => 'Brand new'],
    ]);

    expect([$result->created, $result->updated, $result->errorCount])->toBe([1, 1, 0]);
    expect(Post::orderBy('id')->pluck('title')->all())->toBe(['First', 'Second, edited', 'Brand new']);
    expect($first->fresh()->title)->toBe('First');
});

test('an id the table does not have is a row error not a new record', function (bool $fast) {
    $errors = [];

    $result = importByPrimaryKeyImport([['ID' => '999', 'Title' => 'Ghost']], fast: $fast, onRowError: function (ImportRowError $error) use (&$errors) {
        $errors[] = $error->messages[0];
    });

    expect([$result->created, $result->errorCount])->toBe([0, 1]);
    expect(Post::count())->toBe(0);
    $this->assertStringContainsString('No record with [id] 999 is listed in this table.', $errors[0]);
})->with('upsertSpeeds');

dataset('upsertSpeeds', fn () => ['row by row' => [false], 'fast' => [true]]);

test('an id of a record outside the table is not overwritten', function () {
    $hidden = Post::create(['title' => 'Hidden']);
    $errors = [];

    $result = importByPrimaryKeyImport([['ID' => (string) $hidden->id, 'Title' => 'Overwritten']], builder: importByPrimaryKeyBuilder()->modifyQueryUsing(fn ($query) => $query->where('title', '!=', 'Hidden')), onRowError: function (ImportRowError $error) use (&$errors) {
        $errors[] = $error->messages[0];
    });

    expect($result->errorCount)->toBe(1);
    expect($hidden->fresh()->title)->toBe('Hidden');
    $this->assertStringContainsString('already exists outside of this data table', $errors[0]);
});

test('a row without an id is created without filling the blank id', function () {
    // Filling the blank id would throw here: id is not fillable.
    Model::preventSilentlyDiscardingAttributes(true);

    try {
        $result = importByPrimaryKeyImport([['ID' => '', 'Title' => 'Brand new']]);

        expect([$result->created, $result->errorCount])->toBe([1, 0]);
        expect(Post::sole()->title)->toBe('Brand new');
    } finally {
        Model::preventSilentlyDiscardingAttributes(false);
    }
});

test('fast upsert by id updates and creates too', function () {
    $post = Post::create(['title' => 'Old']);

    $result = importByPrimaryKeyImport([
        ['ID' => (string) $post->id, 'Title' => 'New'],
        ['ID' => '', 'Title' => 'Created'],
    ], fast: true);

    expect([$result->created, $result->updated, $result->errorCount])->toBe([1, 1, 0]);
    expect(Post::orderBy('id')->pluck('title')->all())->toBe(['New', 'Created']);
});

test('fast upsert by id matches an id written with leading zeros', function () {
    Post::create(['title' => 'Before']);
    $post = Post::create(['title' => 'Old']);

    $result = importByPrimaryKeyImport([['ID' => '00'.$post->id, 'Title' => 'New']], fast: true);

    expect([$result->created, $result->updated, $result->errorCount])->toBe([0, 1, 0]);
    expect(Post::orderBy('id')->pluck('title')->all())->toBe(['Before', 'New']);
});

test('fast upsert by id matches an id written with spaces around it', function () {
    $post = Post::create(['title' => 'Old']);

    $result = importByPrimaryKeyImport([['ID' => ' '.$post->id.' ', 'Title' => 'New']], fast: true);

    expect([$result->created, $result->updated, $result->errorCount])->toBe([0, 1, 0]);
    expect($post->fresh()->title)->toBe('New');
});

test('the id column of the file is offered for mapping and matched on its own', function () {
    $test = Livewire::test(PostsImportedById::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "id,title\n1,Hello\n"))
        ->call('prepareDataTableImport', 'posts');

    $test->assertSet('dataTableImportHeader', ['id', 'title'])
        ->assertSet('dataTableImportMapping', ['id', 'title']);
});

function importByPrimaryKeyBuilder(): DataTableBuilder
{
    return DataTableBuilder::make(name: 'posts')->for(Post::class)->column(TextColumn::make('title'));
}

function importByPrimaryKeyImport(array $rows, bool $fast = false, ?DataTableBuilder $builder = null, ?\Closure $onRowError = null): ImportResult
{
    $builder = ($builder ?? importByPrimaryKeyBuilder())->importable(fn ($config) => $config->upsert(['id'], fast: $fast));
    $config = $builder->getImportConfiguration();

    return (new DataTableImporter)->run(
        $builder,
        $config,
        new ArrayImportReader(['ID', 'Title'], $rows),
        new ColumnMapping(['ID' => 'id', 'Title' => 'title'], array_keys($config->getFields())),
        onRowError: $onRowError,
    );
}

class PostsImportedById extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->importable(fn ($config) => $config->upsert(['id']));
    }

    public function render()
    {
        return '<div>{{ $this->posts() }}</div>';
    }
}
