<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Events\DataTableExportFinished;
use Datalogix\DataTable\Events\DataTableImportFinished;
use Datalogix\DataTable\Jobs\ExportDataTableJob;
use Datalogix\DataTable\Jobs\ImportDataTableJob;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use RuntimeException;

/**
 * What the finished events tell a listener, and that a listener can't break the export or import it hears about.
 */
class DataTableFinishedEventsTest extends TestCase
{
    public function test_an_export_in_the_request_dispatches_the_finished_event_with_who_started_it(): void
    {
        Event::fake([DataTableExportFinished::class]);
        Post::create(['title' => 'First post', 'slug' => 'first-post']);

        $user = new User;
        $user->id = 7;
        $this->actingAs($user);

        $test = Livewire::test(PostsTable::class)->call('exportDataTable', 'posts', 'csv');
        $componentName = $test->instance()->getName();

        Event::assertDispatched(DataTableExportFinished::class, function (DataTableExportFinished $event) use ($componentName) {
            $status = DataTableStatusStore::get('export', $event->exportId);

            return $event->dataTableKey === 'posts'
                && $event->path === $status['path']
                && $event->filename === $status['filename']
                && $event->componentName === $componentName
                && $event->startedBy === ['guard' => 'web', 'id' => 7];
        });
    }

    public function test_a_listener_that_throws_still_sends_the_browser_to_the_export_download(): void
    {
        Exceptions::fake();
        Event::listen(DataTableExportFinished::class, fn () => throw new RuntimeException('mail server down'));
        Post::create(['title' => 'First post', 'slug' => 'first-post']);

        $test = Livewire::test(PostsTable::class)->call('exportDataTable', 'posts', 'csv');

        $this->assertStringContainsString('First post', $this->followDownload($test)->streamedContent());
        Exceptions::assertReported(fn (RuntimeException $exception) => $exception->getMessage() === 'mail server down');
    }

    public function test_a_listener_that_throws_leaves_the_export_job_finished(): void
    {
        Storage::fake('local');
        Exceptions::fake();
        Event::listen(DataTableExportFinished::class, fn () => throw new RuntimeException('mail server down'));
        Post::create(['title' => 'First post', 'slug' => 'first-post']);

        $exportId = (string) Str::uuid();
        DataTableStatusStore::start('export', $exportId);

        $this->exportJob($exportId)->handle();

        $this->assertSame('finished', DataTableStatusStore::get('export', $exportId)['status']);
        Storage::disk('local')->assertExists("datatable-exports/{$exportId}.csv");
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_the_export_job_tells_the_listener_which_component_and_file_it_was(): void
    {
        Storage::fake('local');
        Event::fake([DataTableExportFinished::class]);

        $exportId = (string) Str::uuid();
        DataTableStatusStore::start('export', $exportId);

        $job = $this->exportJob($exportId);
        $job->handle();

        Event::assertDispatched(DataTableExportFinished::class, fn (DataTableExportFinished $event) => $event->componentName === $job->componentName
            && $event->filename === DataTableStatusStore::get('export', $exportId)['filename']
            && $event->startedBy === null);
    }

    public function test_an_import_with_errors_tells_the_listener_where_the_error_report_was_written(): void
    {
        Storage::fake('local');
        Event::fake([DataTableImportFinished::class]);

        $importId = (string) Str::uuid();
        $path = "datatable-imports/{$importId}.csv";
        Storage::disk('local')->put($path, "Title,Slug\nHello world,hello-world\n,blank-title\n");
        DataTableStatusStore::start('import', $importId);

        $job = new ImportDataTableJob(
            componentName: Livewire::test(PostsTable::class)->instance()->getName(),
            dataTableKey: 'posts',
            mountState: [],
            disk: 'local',
            path: $path,
            format: 'csv',
            columnMapping: ['Title' => 'title', 'Slug' => 'slug'],
            importId: $importId,
        );
        $job->handle();

        Event::assertDispatched(DataTableImportFinished::class, fn (DataTableImportFinished $event) => $event->importId === $importId
            && $event->result->errorCount === 1
            && $event->errorReportPath === "datatable-imports/{$importId}-errors.csv"
            && $event->errorReportDisk === 'local'
            && $event->componentName === $job->componentName
            && $event->startedBy === null);
    }

    public function test_the_export_job_tells_the_listener_who_started_it(): void
    {
        Storage::fake('local');
        Event::fake([DataTableExportFinished::class]);
        $user = $this->createUser();

        $exportId = (string) Str::uuid();
        DataTableStatusStore::start('export', $exportId);

        $this->exportJob($exportId, ['guard' => 'web', 'id' => $user->id])->handle();

        Event::assertDispatched(DataTableExportFinished::class, fn (DataTableExportFinished $event) => $event->startedBy === ['guard' => 'web', 'id' => $user->id]);
    }

    public function test_the_import_job_tells_the_listener_who_started_it(): void
    {
        Storage::fake('local');
        Event::fake([DataTableImportFinished::class]);
        $user = $this->createUser();

        $importId = (string) Str::uuid();
        $path = "datatable-imports/{$importId}.csv";
        Storage::disk('local')->put($path, "Title\nHello world\n");
        DataTableStatusStore::start('import', $importId);

        (new ImportDataTableJob(
            componentName: Livewire::test(PostsTable::class)->instance()->getName(),
            dataTableKey: 'posts',
            mountState: [],
            disk: 'local',
            path: $path,
            format: 'csv',
            columnMapping: ['Title' => 'title'],
            importId: $importId,
            auth: ['guard' => 'web', 'id' => $user->id],
        ))->handle();

        Event::assertDispatched(DataTableImportFinished::class, fn (DataTableImportFinished $event) => $event->startedBy === ['guard' => 'web', 'id' => $user->id]);
    }

    protected function createUser(): User
    {
        Schema::create('users', function ($table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        return User::forceCreate(['name' => 'Ada']);
    }

    protected function exportJob(string $exportId, ?array $auth = null): ExportDataTableJob
    {
        return new ExportDataTableJob(
            componentName: Livewire::test(PostsTable::class)->instance()->getName(),
            dataTableKey: 'posts',
            mountState: [],
            format: 'csv',
            state: null,
            columns: ['title'],
            exportId: $exportId,
            auth: $auth,
        );
    }
}
