<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Jobs\ExportDataTableJob;
use Datalogix\DataTable\Jobs\ImportDataTableJob;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTableScopedToUser;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;

/**
 * A queue worker has nobody logged in. These dispatch the job from a real Livewire request as a
 * logged-in user, then log out before handling it — the way a worker would see it.
 */
class DataTableJobAuthContextTest extends TestCase
{
    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function ($table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        $this->user = User::forceCreate(['name' => 'Ada']);

        Storage::fake('local');
        Bus::fake();
    }

    protected function simulateWorker(): void
    {
        Auth::forgetGuards();
    }

    public function test_the_export_job_captures_who_started_it(): void
    {
        Post::create(['title' => 'Ada first']);

        $this->actingAs($this->user);

        Livewire::test(PostsTableScopedToUser::class)->call('exportDataTable', 'posts', 'csv');

        Bus::assertDispatched(ExportDataTableJob::class, fn (ExportDataTableJob $job) => $job->auth === ['guard' => 'web', 'id' => $this->user->id]);
    }

    public function test_the_export_job_runs_authorized_and_scoped_as_that_user(): void
    {
        Post::create(['title' => 'Ada first']);
        Post::create(['title' => 'Bob first']);

        $this->actingAs($this->user);

        $test = Livewire::test(PostsTableScopedToUser::class)->call('exportDataTable', 'posts', 'csv');
        $exportId = $test->get('dataTableExportJobs.posts.id');
        $job = Bus::dispatched(ExportDataTableJob::class)->first();

        $this->simulateWorker();

        $job->handle();

        $content = Storage::disk('local')->get("datatable-exports/{$exportId}.csv");

        $this->assertStringContainsString('Ada first', $content);
        $this->assertStringNotContainsString('Bob first', $content);
        $this->assertSame('finished', DataTableStatusStore::get('export', $exportId)['status']);
        $this->assertFalse(Auth::guard('web')->hasUser());
    }

    public function test_an_export_job_started_by_a_guest_still_runs_as_a_guest(): void
    {
        Post::create(['title' => 'Ada first']);

        $this->actingAs($this->user);

        Livewire::test(PostsTableScopedToUser::class)->call('exportDataTable', 'posts', 'csv');

        $job = Bus::dispatched(ExportDataTableJob::class)->first();
        $guestJob = new ExportDataTableJob(
            componentName: $job->componentName,
            dataTableKey: $job->dataTableKey,
            mountState: $job->mountState,
            format: $job->format,
            state: $job->state,
            recordKeys: $job->recordKeys,
            columns: $job->columns,
            exportId: $job->exportId,
        );

        $this->simulateWorker();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Data table [posts] export is no longer authorized.');

        $guestJob->handle();
    }

    public function test_the_import_job_captures_who_started_it_and_runs_as_that_user(): void
    {
        $this->actingAs($this->user);

        $test = Livewire::test(PostsTableScopedToUser::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nAda imported\n"))
            ->call('prepareDataTableImport', 'posts')
            ->set('dataTableImportMapping', ['title' => 'title'])
            ->call('runDataTableImport', 'posts');

        $importId = $test->get('dataTableImportJobs.posts.id');

        Bus::assertDispatched(ImportDataTableJob::class, fn (ImportDataTableJob $job) => $job->auth === ['guard' => 'web', 'id' => $this->user->id]);

        $job = Bus::dispatched(ImportDataTableJob::class)->first();

        $this->simulateWorker();

        $job->handle();

        $this->assertSame(1, DataTableStatusStore::get('import', $importId)['created']);
        $this->assertTrue(Post::where('title', 'Ada imported')->exists());
        $this->assertFalse(Auth::guard('web')->hasUser());
    }
}
