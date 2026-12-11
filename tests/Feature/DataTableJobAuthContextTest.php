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

uses(TestCase::class);

beforeEach(function () {
    Schema::create('users', function ($table) {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });

    $this->user = User::forceCreate(['name' => 'Ada']);

    Storage::fake('local');
    Bus::fake();
});

function simulateWorker(): void
{
    Auth::forgetGuards();
}

test('the export job captures who started it', function () {
    Post::create(['title' => 'Ada first']);

    $this->actingAs($this->user);

    Livewire::test(PostsTableScopedToUser::class)->call('exportDataTable', 'posts', 'csv');

    Bus::assertDispatched(ExportDataTableJob::class, fn (ExportDataTableJob $job) => $job->auth === ['guard' => 'web', 'id' => $this->user->id]);
});

test('the export job runs authorized and scoped as that user', function () {
    Post::create(['title' => 'Ada first']);
    Post::create(['title' => 'Bob first']);

    $this->actingAs($this->user);

    $test = Livewire::test(PostsTableScopedToUser::class)->call('exportDataTable', 'posts', 'csv');
    $exportId = $test->get('dataTableExportJobs.posts.id');
    $job = Bus::dispatched(ExportDataTableJob::class)->first();

    simulateWorker();

    $job->handle();

    $content = Storage::disk('local')->get("datatable-exports/{$exportId}.csv");

    $this->assertStringContainsString('Ada first', $content);
    $this->assertStringNotContainsString('Bob first', $content);
    expect(DataTableStatusStore::get('export', $exportId)['status'])->toBe('finished');
    expect(Auth::guard('web')->hasUser())->toBeFalse();
});

test('an export job started by a guest still runs as a guest', function () {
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
        columns: $job->columns,
        exportId: $job->exportId,
    );

    simulateWorker();

    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage('Data table [posts] export is no longer authorized.');

    $guestJob->handle();
});

test('the import job captures who started it and runs as that user', function () {
    $this->actingAs($this->user);

    $test = Livewire::test(PostsTableScopedToUser::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nAda imported\n"))
        ->call('prepareDataTableImport', 'posts')
        ->set('dataTableImportMapping', ['title' => 'title'])
        ->call('runDataTableImport', 'posts');

    $importId = $test->get('dataTableImportJobs.posts.id');

    Bus::assertDispatched(ImportDataTableJob::class, fn (ImportDataTableJob $job) => $job->auth === ['guard' => 'web', 'id' => $this->user->id]);

    $job = Bus::dispatched(ImportDataTableJob::class)->first();

    simulateWorker();

    $job->handle();

    expect(DataTableStatusStore::get('import', $importId)['created'])->toBe(1);
    expect(Post::where('title', 'Ada imported')->exists())->toBeTrue();
    expect(Auth::guard('web')->hasUser())->toBeFalse();
});
