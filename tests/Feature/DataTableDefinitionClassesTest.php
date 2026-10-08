<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Export\ExportConfiguration;
use Datalogix\DataTable\Export\ExportDefinition;
use Datalogix\DataTable\Import\ImportDefinition;
use Datalogix\DataTable\Import\UpsertStrategy;
use Datalogix\DataTable\Jobs\ExportDataTableJob;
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

class DataTableDefinitionClassesTest extends TestCase
{
    protected function builder(): DataTableBuilder
    {
        return DataTableBuilder::make(key: 'definitions')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'));
    }

    public function test_an_export_class_given_by_name_is_built_by_the_container_and_configures_the_export(): void
    {
        $config = $this->builder()->exportable(PostsExport::class)->exportConfiguration();

        // PostsExport's constructor got ExportSettings from the container, which hides "slug".
        $this->assertTrue($config->isColumnExportable('title'));
        $this->assertFalse($config->isColumnExportable('slug'));
        $this->assertSame(2, $config->getChunkSize());
    }

    public function test_the_container_can_hand_the_class_a_dependency_of_the_app(): void
    {
        $this->app->instance(ExportSettings::class, new ExportSettings(hiddenColumns: ['title']));

        $config = $this->builder()->exportable(PostsExport::class)->exportConfiguration();

        $this->assertFalse($config->isColumnExportable('title'));
        $this->assertTrue($config->isColumnExportable('slug'));
    }

    public function test_an_export_class_can_be_given_already_made(): void
    {
        $config = $this->builder()->exportable(new PostsExport(new ExportSettings([])))->exportConfiguration();

        $this->assertTrue($config->isColumnExportable('slug'));
    }

    public function test_an_anonymous_class_works_too(): void
    {
        $config = $this->builder()->exportable(new class implements ExportDefinition
        {
            public function configure(ExportConfiguration $config): void
            {
                $config->async(10);
            }
        })->exportConfiguration();

        $this->assertSame(10, $config->asyncThreshold());
    }

    public function test_an_import_class_configures_the_import(): void
    {
        $config = $this->builder()->importable(PostsImport::class)->importConfiguration();

        $this->assertSame(UpsertStrategy::Upsert, $config->strategy());
        $this->assertSame(['slug'], $config->upsertKeys());
        $this->assertTrue($config->findField('title')->isRequired());
        $this->assertSame('Título', $config->findField('title')->getLabel());
    }

    public function test_a_closure_and_nothing_at_all_still_work(): void
    {
        $this->assertFalse($this->builder()->exportable(fn ($config) => $config->except(['slug']))->exportConfiguration()->isColumnExportable('slug'));
        $this->assertTrue($this->builder()->exportable()->isExportable());
        $this->assertTrue($this->builder()->importable()->isImportable());
    }

    public function test_a_class_that_is_not_a_definition_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('['.PostsImport::class.'] must implement ['.ExportDefinition::class.'].');

        $this->builder()->exportable(PostsImport::class);
    }

    public function test_an_object_that_is_not_a_definition_is_refused_by_the_signature(): void
    {
        $this->expectException(TypeError::class);

        $this->builder()->importable(new PostsExport(new ExportSettings));
    }

    public function test_the_resolver_names_what_an_object_is_missing(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('['.PostsExport::class.'] must implement ['.ImportDefinition::class.'].');

        DefinitionResolver::resolve(new PostsExport(new ExportSettings), ImportDefinition::class);
    }

    public function test_a_background_export_rebuilds_the_class_based_export_in_the_worker(): void
    {
        Storage::fake('local');
        Post::create(['title' => 'Hello', 'slug' => 'hello']);

        (new ExportDataTableJob(
            componentName: Livewire::test(PostsTableWithDefinitionClasses::class)->instance()->getName(),
            dataTableKey: 'posts',
            mountState: [],
            format: 'csv',
            state: null,
            recordKeys: null,
            columns: null,
            exportId: 'definitions',
        ))->handle();

        $content = Storage::disk('local')->get('datatable-exports/definitions.csv');

        $this->assertStringContainsString('Hello', $content);
        $this->assertStringNotContainsString('hello', $content);
    }
}
