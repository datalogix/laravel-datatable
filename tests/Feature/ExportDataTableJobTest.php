<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Events\DataTableExportFinished;
use Datalogix\DataTable\Exceptions\DataTableJobException;
use Datalogix\DataTable\Jobs\ExportDataTableJob;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Tests\Fixtures\FlatNameExportablePostsTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsExportAsyncTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableExportUnauthorized;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithoutExport;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use LogicException;

class ExportDataTableJobTest extends TestCase
{
    public function test_a_table_with_an_empty_name_gets_a_file_named_after_its_key(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::create(2026, 9, 23, 10, 30, 0));

        try {
            $exportId = (string) Str::uuid();

            (new ExportDataTableJob(
                componentName: Livewire::test(FlatNameExportablePostsTable::class)->instance()->getName(),
                dataTableKey: 'flatTable',
                mountState: [],
                format: 'csv',
                state: null,
                columns: null,
                exportId: $exportId,
            ))->handle();

            $this->assertSame('flattable-2026-09-23-103000.csv', DataTableStatusStore::get('export', $exportId)['filename']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_handling_the_job_writes_the_file_to_the_local_disk_and_marks_the_status_finished(): void
    {
        Storage::fake('local');
        Event::fake();

        Post::create(['title' => 'First post', 'slug' => 'first-post']);

        $componentName = Livewire::test(PostsExportAsyncTable::class)->instance()->getName();
        $exportId = (string) Str::uuid();

        DataTableStatusStore::start('export', $exportId);

        $job = new ExportDataTableJob(
            componentName: $componentName,
            dataTableKey: 'posts',
            mountState: [],
            format: 'csv',
            state: null,
            columns: ['title'],
            exportId: $exportId,
        );

        $job->handle();

        $path = "datatable-exports/{$exportId}.csv";

        Storage::disk('local')->assertExists($path);

        $status = DataTableStatusStore::get('export', $exportId);

        $this->assertSame('finished', $status['status']);
        $this->assertSame('local', $status['disk']);
        $this->assertSame($path, $status['path']);
        $this->assertNotEmpty($status['filename']);
        $this->assertStringEndsWith('.csv', $status['filename']);

        $content = Storage::disk('local')->get($path);
        $this->assertStringContainsString('Title', $content);
        $this->assertStringContainsString('First post', $content);

        Event::assertDispatched(DataTableExportFinished::class, function (DataTableExportFinished $event) use ($exportId, $path) {
            return $event->exportId === $exportId
                && $event->dataTableKey === 'posts'
                && $event->disk === 'local'
                && $event->path === $path;
        });
    }

    public function test_handling_the_job_throws_a_logic_exception_instead_of_fataling_when_the_data_table_is_not_exportable(): void
    {
        $componentName = Livewire::test(PostsTableWithoutExport::class)->instance()->getName();

        $job = new ExportDataTableJob(
            componentName: $componentName,
            dataTableKey: 'posts',
            mountState: [],
            format: 'csv',
            state: null,
            columns: null,
            exportId: (string) Str::uuid(),
        );

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Data table [posts] is not exportable.');

        $job->handle();
    }

    public function test_handling_the_job_throws_a_job_exception_with_a_user_message_when_the_export_is_no_longer_authorized(): void
    {
        $componentName = Livewire::test(PostsTableExportUnauthorized::class)->instance()->getName();

        $job = new ExportDataTableJob(
            componentName: $componentName,
            dataTableKey: 'posts',
            mountState: [],
            format: 'csv',
            state: null,
            columns: null,
            exportId: (string) Str::uuid(),
        );

        try {
            $job->handle();
            $this->fail('Expected a DataTableJobException.');
        } catch (DataTableJobException $exception) {
            $this->assertSame('Data table [posts] export is no longer authorized.', $exception->getMessage());
            $this->assertSame(['You are no longer allowed to export this table.', []], $exception->userMessage());
        }
    }

    public function test_failed_deletes_the_partial_file_and_marks_the_status_failed(): void
    {
        Storage::fake('local');

        $exportId = (string) Str::uuid();
        $path = "datatable-exports/{$exportId}.csv";

        Storage::disk('local')->put($path, 'partial,content');
        DataTableStatusStore::start('export', $exportId);

        $job = new ExportDataTableJob(
            componentName: 'irrelevant',
            dataTableKey: 'posts',
            mountState: [],
            format: 'csv',
            state: null,
            columns: null,
            exportId: $exportId,
        );

        $job->failed(new \Exception('boom'));

        Storage::disk('local')->assertMissing($path);
        $this->assertSame(['status' => 'failed'], DataTableStatusStore::get('export', $exportId));
    }

    public function test_a_timeout_after_the_export_finished_leaves_it_finished(): void
    {
        Storage::fake('local');
        Post::create(['title' => 'First post']);

        $exportId = (string) Str::uuid();
        DataTableStatusStore::start('export', $exportId);

        $job = new ExportDataTableJob(
            componentName: Livewire::test(PostsExportAsyncTable::class)->instance()->getName(),
            dataTableKey: 'posts',
            mountState: [],
            format: 'csv',
            state: null,
            columns: null,
            exportId: $exportId,
        );

        $job->handle();

        // The worker's timeout goes off while a slow listener of the finished event still runs.
        $job->failed(new TimeoutExceededException('Timed out.'));

        $this->assertSame('finished', DataTableStatusStore::get('export', $exportId)['status']);
        Storage::disk('local')->assertExists("datatable-exports/{$exportId}.csv");
    }

    public function test_an_export_no_longer_authorized_tells_the_user_why_it_failed(): void
    {
        $exportId = (string) Str::uuid();

        $job = new ExportDataTableJob(
            componentName: 'irrelevant',
            dataTableKey: 'posts',
            mountState: [],
            format: 'csv',
            state: null,
            columns: null,
            exportId: $exportId,
        );

        $job->failed(new DataTableJobException('log text', 'You are no longer allowed to export this table.'));

        $this->assertSame('You are no longer allowed to export this table.', DataTableStatusStore::failureMessage(DataTableStatusStore::get('export', $exportId), 'The export failed.'));
    }

    public function test_handling_the_job_persists_the_export_onto_a_remote_disk_and_cleans_up_the_local_temp_file(): void
    {
        Storage::fake('remote');
        config(['filesystems.disks.remote.driver' => 's3']);
        config(['datatable.export.disk' => 'remote']);

        Post::create(['title' => 'Remote post', 'slug' => 'remote-post']);

        $componentName = Livewire::test(PostsExportAsyncTable::class)->instance()->getName();
        $exportId = (string) Str::uuid();

        DataTableStatusStore::start('export', $exportId);

        $tempFilesBefore = glob(sys_get_temp_dir().'/datatable-export-*') ?: [];

        $job = new ExportDataTableJob(
            componentName: $componentName,
            dataTableKey: 'posts',
            mountState: [],
            format: 'csv',
            state: null,
            columns: null,
            exportId: $exportId,
        );

        $job->handle();

        $path = "datatable-exports/{$exportId}.csv";

        Storage::disk('remote')->assertExists($path);
        $this->assertStringContainsString('Remote post', Storage::disk('remote')->get($path));

        $tempFilesAfter = glob(sys_get_temp_dir().'/datatable-export-*') ?: [];
        $this->assertSame($tempFilesBefore, $tempFilesAfter);

        $this->assertSame('finished', DataTableStatusStore::get('export', $exportId)['status']);
    }

    public function test_the_queue_connection_name_and_timeout_come_from_the_config(): void
    {
        config(['datatable.export.queue' => ['connection' => 'redis', 'name' => 'exports', 'timeout' => 120]]);

        $job = new ExportDataTableJob('component', 'posts', [], 'csv', null, null, 'id');

        $this->assertSame('redis', $job->connection);
        $this->assertSame('exports', $job->queue);
        $this->assertSame(120, $job->timeout);
    }

    public function test_the_job_uses_the_default_queue_when_nothing_is_configured(): void
    {
        $job = new ExportDataTableJob('component', 'posts', [], 'csv', null, null, 'id');

        $this->assertNull($job->connection);
        $this->assertNull($job->queue);
        $this->assertSame(600, $job->timeout);
    }

    public function test_a_background_export_keeps_the_separator_the_user_picked(): void
    {
        Storage::fake('local');
        Post::create(['title' => 'Hello', 'slug' => 'hello']);

        $exportId = (string) Str::uuid();

        (new ExportDataTableJob(
            componentName: Livewire::test(PostsTable::class)->instance()->getName(),
            dataTableKey: 'posts',
            mountState: [],
            format: 'csv',
            state: null,
            columns: null,
            exportId: $exportId,
            delimiter: ';',
        ))->handle();

        $content = Storage::disk('local')->get("datatable-exports/{$exportId}.csv");

        $this->assertStringContainsString('Title;Slug', $content);
        $this->assertStringContainsString('Hello;hello', $content);
    }

    public function test_the_export_job_writes_the_file_in_the_locale_it_was_started_in(): void
    {
        Storage::fake('local');
        Lang::addLines(['*.Title' => 'Título'], 'pt_BR');
        app()->setLocale('en');
        Post::create(['title' => 'Hello']);

        $exportId = (string) Str::uuid();

        (new ExportDataTableJob(
            componentName: Livewire::test(PostsTable::class)->instance()->getName(),
            dataTableKey: 'posts',
            mountState: [],
            format: 'csv',
            state: null,
            columns: ['title'],
            exportId: $exportId,
            locale: 'pt_BR',
        ))->handle();

        $this->assertStringContainsString('Título', Storage::disk('local')->get("datatable-exports/{$exportId}.csv"));
        $this->assertSame('en', app()->getLocale());
    }

    public function test_starting_a_background_export_passes_the_locale_to_the_job(): void
    {
        Bus::fake();
        Post::create(['title' => 'Hello']);
        app()->setLocale('pt_BR');

        Livewire::test(PostsExportAsyncTable::class)->call('exportDataTable', 'posts', 'csv');

        Bus::assertDispatched(ExportDataTableJob::class, fn (ExportDataTableJob $job) => $job->locale === 'pt_BR');
    }

    public function test_starting_a_background_export_passes_the_separator_to_the_job(): void
    {
        Bus::fake();
        Post::create(['title' => 'Hello']);

        Livewire::test(PostsExportAsyncTable::class)->call('exportDataTable', 'posts', 'csv', null, null, ';');

        Bus::assertDispatched(ExportDataTableJob::class, fn (ExportDataTableJob $job) => $job->delimiter === ';');
    }
}
