<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Export\ExportConfiguration;
use Datalogix\DataTable\Export\ExportDefinition;
use Datalogix\DataTable\Import\ImportDefinition;
use Datalogix\DataTable\Import\UpsertStrategy;
use Datalogix\DataTable\Jobs\ExportDataTableJob;
use Datalogix\DataTable\Jobs\ImportDataTableJob;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Support\DefinitionResolver;
use Datalogix\DataTable\Tests\Fixtures\ExportSettings;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsExport;
use Datalogix\DataTable\Tests\Fixtures\PostsImport;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithDefinitionClasses;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Livewire;
use TypeError;

uses(TestCase::class);

function definitionClassesBuilder(): DataTableBuilder
{
    return DataTableBuilder::make(key: 'definitions')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('slug'));
}

test('an export class given by name is built by the container and configures the export', function () {
    $config = definitionClassesBuilder()->exportable(PostsExport::class)->getExportConfiguration();

    // PostsExport's constructor got ExportSettings from the container, which hides "slug".
    expect($config->isColumnExportable('title'))->toBeTrue();
    expect($config->isColumnExportable('slug'))->toBeFalse();
    expect($config->getChunkSize())->toBe(2);
});

test('the container can hand the class a dependency of the app', function () {
    $this->app->instance(ExportSettings::class, new ExportSettings(hiddenColumns: ['title']));

    $config = definitionClassesBuilder()->exportable(PostsExport::class)->getExportConfiguration();

    expect($config->isColumnExportable('title'))->toBeFalse();
    expect($config->isColumnExportable('slug'))->toBeTrue();
});

test('an export class can be given already made', function () {
    $config = definitionClassesBuilder()->exportable(new PostsExport(new ExportSettings([])))->getExportConfiguration();

    expect($config->isColumnExportable('slug'))->toBeTrue();
});

test('an anonymous class works too', function () {
    $config = definitionClassesBuilder()->exportable(new class implements ExportDefinition
    {
        public function configure(ExportConfiguration $config): void
        {
            $config->async(10);
        }
    })->getExportConfiguration();

    expect($config->getAsyncThreshold())->toBe(10);
});

test('an import class configures the import', function () {
    $config = definitionClassesBuilder()->importable(PostsImport::class)->getImportConfiguration();

    expect($config->getStrategy())->toBe(UpsertStrategy::Upsert);
    expect($config->getUpsertKeys())->toBe(['slug']);
    expect($config->findField('title')->isRequired())->toBeTrue();
    expect($config->findField('title')->getLabel())->toBe('Título');
});

test('a closure and nothing at all still work', function () {
    expect(definitionClassesBuilder()->exportable(fn ($config) => $config->except(['slug']))->getExportConfiguration()->isColumnExportable('slug'))->toBeFalse();
    expect(definitionClassesBuilder()->exportable()->isExportable())->toBeTrue();
    expect(definitionClassesBuilder()->importable()->isImportable())->toBeTrue();
});

test('a class that is not a definition is refused', function () {
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('['.PostsImport::class.'] must implement ['.ExportDefinition::class.'].');

    definitionClassesBuilder()->exportable(PostsImport::class);
});

test('an object that is not a definition is refused by the signature', function () {
    $this->expectException(TypeError::class);

    definitionClassesBuilder()->importable(new PostsExport(new ExportSettings));
});

test('the resolver names what an object is missing', function () {
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('['.PostsExport::class.'] must implement ['.ImportDefinition::class.'].');

    DefinitionResolver::resolve(new PostsExport(new ExportSettings), ImportDefinition::class);
});

test('a background export rebuilds the class based export in the worker', function () {
    Post::create(['title' => 'Hello', 'slug' => 'hello']);

    (new ExportDataTableJob(
        componentName: Livewire::test(PostsTableWithDefinitionClasses::class)->instance()->getName(),
        dataTableKey: 'posts',
        mountState: [],
        format: 'csv',
        state: null,
        columns: null,
        exportId: 'definitions',
    ))->handle();

    $content = Storage::disk('local')->get('datatable-exports/definitions.csv');

    $this->assertStringContainsString('Hello', $content);
    $this->assertStringNotContainsString('hello', $content);
});

test('a background export builds the class with the apps dependency in the worker', function () {
    Post::create(['title' => 'Hello', 'slug' => 'hello']);
    $this->app->instance(ExportSettings::class, new ExportSettings(hiddenColumns: ['title']));

    (new ExportDataTableJob(
        componentName: Livewire::test(PostsTableWithDefinitionClasses::class)->instance()->getName(),
        dataTableKey: 'posts',
        mountState: [],
        format: 'csv',
        state: null,
        columns: null,
        exportId: 'definitions',
    ))->handle();

    $content = Storage::disk('local')->get('datatable-exports/definitions.csv');

    $this->assertStringContainsString('hello', $content);
    $this->assertStringNotContainsString('Hello', $content);
});

test('a background import rebuilds the class based import in the worker', function () {
    Post::create(['title' => 'Old', 'slug' => 'hello']);
    Storage::disk('local')->put('datatable-imports/definitions.csv', "Title,Slug\nHello,hello\nNew,new\n");
    DataTableStatusStore::start('import', 'definitions');

    (new ImportDataTableJob(
        componentName: Livewire::test(PostsTableWithDefinitionClasses::class)->instance()->getName(),
        dataTableKey: 'posts',
        mountState: [],
        disk: 'local',
        path: 'datatable-imports/definitions.csv',
        format: 'csv',
        columnMapping: ['Title' => 'title', 'Slug' => 'slug'],
        importId: 'definitions',
    ))->handle();

    // PostsImport upserts by slug: "hello" is updated in place, "new" is created.
    expect(Post::count())->toBe(2);
    expect(Post::orderBy('slug')->pluck('title', 'slug')->all())->toBe(['hello' => 'Hello', 'new' => 'New']);
});
