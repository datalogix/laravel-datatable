<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Events\DataTableExportFinished;
use Datalogix\DataTable\Exceptions\DataTableJobException;
use Datalogix\DataTable\Export\DataTableExporter;
use Datalogix\DataTable\Jobs\ExportDataTableJob;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Support\LocalPath;
use Datalogix\DataTable\Tests\Fixtures\FlatNamePostsTable;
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
use Livewire\Component;
use Livewire\Livewire;
use LogicException;
use ReflectionProperty;

uses(TestCase::class);

test('a table with an empty name gets a file named after its key', function () {
    Storage::fake('local');
    Carbon::setTestNow(Carbon::create(2026, 9, 23, 10, 30, 0));

    try {
        $exportId = (string) Str::uuid();

        exportDataTableJobExportJob(FlatNamePostsTable::class, $exportId, dataTableKey: 'flatTable')->handle();

        expect(DataTableStatusStore::get('export', $exportId)['filename'])->toBe('flattable-2026-09-23-103000.csv');
    } finally {
        Carbon::setTestNow();
    }
});

test('handling the job writes the file to the local disk and marks the status finished', function () {
    Storage::fake('local');
    Event::fake();

    Post::create(['title' => 'First post', 'slug' => 'first-post']);

    $exportId = (string) Str::uuid();

    DataTableStatusStore::start('export', $exportId);

    exportDataTableJobExportJob(PostsExportAsyncTable::class, $exportId, columns: ['title'])->handle();

    $path = "datatable-exports/{$exportId}.csv";

    Storage::disk('local')->assertExists($path);

    $status = DataTableStatusStore::get('export', $exportId);

    expect($status['status'])->toBe('finished');
    expect($status['disk'])->toBe('local');
    expect($status['path'])->toBe($path);
    expect($status['filename'])->not->toBeEmpty();
    expect($status['filename'])->toEndWith('.csv');

    $content = Storage::disk('local')->get($path);
    $this->assertStringContainsString('Title', $content);
    $this->assertStringContainsString('First post', $content);

    Event::assertDispatched(DataTableExportFinished::class, fn (DataTableExportFinished $event) => $event->exportId === $exportId
        && $event->dataTableKey === 'posts'
        && $event->disk === 'local'
        && $event->path === $path);
});

test('handling the job throws a logic exception instead of fataling when the data table is not exportable', function () {
    $job = exportDataTableJobExportJob(PostsTableWithoutExport::class, (string) Str::uuid());

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('Data table [posts] is not exportable.');

    $job->handle();
});

test('handling the job throws a job exception with a user message when the export is no longer authorized', function () {
    $job = exportDataTableJobExportJob(PostsTableExportUnauthorized::class, (string) Str::uuid());

    try {
        $job->handle();
        $this->fail('Expected a DataTableJobException.');
    } catch (DataTableJobException $exception) {
        expect($exception->getMessage())->toBe('Data table [posts] export is no longer authorized.');
        expect($exception->userMessage())->toBe(['You are no longer allowed to export this table.', []]);
    }
});

test('failed deletes the partial file and marks the status failed', function () {
    Storage::fake('local');

    $exportId = (string) Str::uuid();
    $path = "datatable-exports/{$exportId}.csv";

    Storage::disk('local')->put($path, 'partial,content');
    DataTableStatusStore::start('export', $exportId);

    $job = exportDataTableJobExportJob('irrelevant', $exportId);

    $job->failed(new \Exception('boom'));

    Storage::disk('local')->assertMissing($path);
    expect(DataTableStatusStore::get('export', $exportId))->toBe(['status' => 'failed']);
});

test('a timeout after the export finished leaves it finished', function () {
    Storage::fake('local');
    Post::create(['title' => 'First post']);

    $exportId = (string) Str::uuid();
    DataTableStatusStore::start('export', $exportId);

    $job = exportDataTableJobExportJob(PostsExportAsyncTable::class, $exportId);

    $job->handle();

    // The worker's timeout goes off while a slow listener of the finished event still runs.
    $job->failed(new TimeoutExceededException('Timed out.'));

    expect(DataTableStatusStore::get('export', $exportId)['status'])->toBe('finished');
    Storage::disk('local')->assertExists("datatable-exports/{$exportId}.csv");
});

test('an export no longer authorized tells the user why it failed', function () {
    $exportId = (string) Str::uuid();

    $job = exportDataTableJobExportJob('irrelevant', $exportId);

    $job->failed(new DataTableJobException('log text', 'You are no longer allowed to export this table.'));

    expect(DataTableStatusStore::failureMessage(DataTableStatusStore::get('export', $exportId), 'The export failed.'))->toBe('You are no longer allowed to export this table.');
});

test('handling the job persists the export onto a remote disk and cleans up the local temp file', function () {
    Storage::fake('remote');
    config(['filesystems.disks.remote.driver' => 's3']);
    config(['datatable.export.disk' => 'remote']);

    Post::create(['title' => 'Remote post', 'slug' => 'remote-post']);

    $exportId = (string) Str::uuid();

    DataTableStatusStore::start('export', $exportId);

    // Only the working copy this export made, as it stands while the rows are written: the temporary directory
    // is shared, other processes come and go in it.
    $temporaryFiles = new ReflectionProperty(LocalPath::class, 'temporaryFiles');
    $before = array_keys($temporaryFiles->getValue());
    $copies = [];

    $this->app->resolving(DataTableExporter::class, function () use ($temporaryFiles, $before, &$copies) {
        $copies = array_values(array_filter(array_diff(array_keys($temporaryFiles->getValue()), $before), file_exists(...)));
    });

    exportDataTableJobExportJob(PostsExportAsyncTable::class, $exportId)->handle();

    $path = "datatable-exports/{$exportId}.csv";

    Storage::disk('remote')->assertExists($path);
    $this->assertStringContainsString('Remote post', Storage::disk('remote')->get($path));

    expect($copies)->toHaveCount(1);
    expect(basename($copies[0]))->toStartWith('datatable-');
    expect(array_filter($copies, file_exists(...)))->toBe([]);

    expect(DataTableStatusStore::get('export', $exportId)['status'])->toBe('finished');
});

test('the queue connection name and timeout come from the config', function () {
    config(['datatable.export.queue' => ['connection' => 'redis', 'name' => 'exports', 'timeout' => 120]]);

    $job = new ExportDataTableJob('component', 'posts', [], 'csv', null, null, 'id');

    expect($job->connection)->toBe('redis');
    expect($job->queue)->toBe('exports');
    expect($job->timeout)->toBe(120);
});

test('the job uses the default queue when nothing is configured', function () {
    $job = new ExportDataTableJob('component', 'posts', [], 'csv', null, null, 'id');

    expect($job->connection)->toBeNull();
    expect($job->queue)->toBeNull();
    expect($job->timeout)->toBe(600);
});

test('a background export keeps the separator the user picked', function () {
    Storage::fake('local');
    Post::create(['title' => 'Hello', 'slug' => 'hello']);

    $exportId = (string) Str::uuid();

    exportDataTableJobExportJob(PostsTable::class, $exportId, delimiter: ';')->handle();

    $content = Storage::disk('local')->get("datatable-exports/{$exportId}.csv");

    $this->assertStringContainsString('Title;Slug', $content);
    $this->assertStringContainsString('Hello;hello', $content);
});

test('the export job writes the file in the locale it was started in', function () {
    Storage::fake('local');
    Lang::addLines(['*.Title' => 'Título'], 'pt_BR');
    app()->setLocale('en');
    Post::create(['title' => 'Hello']);

    $exportId = (string) Str::uuid();

    exportDataTableJobExportJob(PostsTable::class, $exportId, columns: ['title'], locale: 'pt_BR')->handle();

    $this->assertStringContainsString('Título', Storage::disk('local')->get("datatable-exports/{$exportId}.csv"));
    expect(app()->getLocale())->toBe('en');
});

test('starting a background export passes the locale to the job', function () {
    Bus::fake();
    Post::create(['title' => 'Hello']);
    app()->setLocale('pt_BR');

    Livewire::test(PostsExportAsyncTable::class)->call('exportDataTable', 'posts', 'csv');

    Bus::assertDispatched(ExportDataTableJob::class, fn (ExportDataTableJob $job) => $job->locale === 'pt_BR');
});

test('starting a background export passes the separator to the job', function () {
    Bus::fake();
    Post::create(['title' => 'Hello']);

    Livewire::test(PostsExportAsyncTable::class)->call('exportDataTable', 'posts', 'csv', null, null, ';');

    Bus::assertDispatched(ExportDataTableJob::class, fn (ExportDataTableJob $job) => $job->delimiter === ';');
});

test('a background export is queued with the format and columns picked', function () {
    Bus::fake();
    Post::create(['title' => 'First post']);

    Livewire::test(PostsExportAsyncTable::class)->call('exportDataTable', 'posts', 'xlsx', null, ['title']);

    Bus::assertDispatched(ExportDataTableJob::class, fn (ExportDataTableJob $job) => $job->format === 'xlsx' && $job->columns === ['title']);
});

test('a background export writes the columns and rows the user saw', function () {
    Bus::fake();
    Storage::fake('local');

    foreach (['Banana', 'Apple', 'Cherry', 'Date'] as $title) {
        Post::create(['title' => $title, 'slug' => strtolower($title)]);
    }

    $test = Livewire::test(SearchableBackgroundExportPostsTable::class)
        ->set('dataTableStates.posts.search', 'a')
        ->call('sortDataTableBy', 'posts', 'title')
        ->call('exportDataTable', 'posts', 'csv', null, ['title'], ',');

    Bus::dispatched(ExportDataTableJob::class)->first()->handle();

    $content = Storage::disk('local')->get('datatable-exports/'.$test->get('dataTableExportJobs.posts.id').'.csv');

    expect(preg_split('/\R/', trim(ltrim($content, "\u{FEFF}"))))->toBe(['Title', 'Apple', 'Banana', 'Date']);
});

test('a background export rebuilds the table with the mount state it was started with', function () {
    Bus::fake();
    Storage::fake('local');
    Post::create(['title' => 'Mine']);
    Post::create(['title' => 'Theirs']);

    $test = Livewire::test(MountStateExportPostsTable::class, ['only' => 'Mine'])
        ->call('exportDataTable', 'posts', 'csv', null, ['title']);

    Bus::dispatched(ExportDataTableJob::class)->first()->handle();

    $content = Storage::disk('local')->get('datatable-exports/'.$test->get('dataTableExportJobs.posts.id').'.csv');

    $this->assertStringContainsString('Mine', $content);
    $this->assertStringNotContainsString('Theirs', $content);
});

test('a background export cancelled while queued writes nothing', function () {
    Storage::fake('local');
    Post::create(['title' => 'First post']);

    $exportId = (string) Str::uuid();
    DataTableStatusStore::start('export', $exportId);
    DataTableStatusStore::cancel('export', $exportId);
    CountingExportPostsTable::$rowsRead = 0;

    try {
        exportDataTableJobExportJob(CountingExportPostsTable::class, $exportId)->handle();

        expect(CountingExportPostsTable::$rowsRead)->toBe(0);
    } finally {
        CountingExportPostsTable::$rowsRead = 0;
    }

    Storage::disk('local')->assertMissing("datatable-exports/{$exportId}.csv");
    expect(DataTableStatusStore::get('export', $exportId)['status'])->toBe('cancelled');
});

/**
 * The job of $component's table, as the queue would run it: $component is a component class, or any name
 * when the job is never handled.
 */
function exportDataTableJobExportJob(string $component, string $exportId, ?array $columns = null, ?string $delimiter = null, ?string $locale = null, string $dataTableKey = 'posts'): ExportDataTableJob
{
    return new ExportDataTableJob(
        componentName: is_subclass_of($component, Component::class) ? Livewire::test($component)->instance()->getName() : $component,
        dataTableKey: $dataTableKey,
        mountState: [],
        format: 'csv',
        state: null,
        columns: $columns,
        exportId: $exportId,
        delimiter: $delimiter,
        locale: $locale,
    );
}

class SearchableBackgroundExportPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title')->searchable()->sortable())
            ->column(TextColumn::make('slug'))
            ->exportable(fn ($config) => $config->async(3));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class MountStateExportPostsTable extends Component
{
    use InteractsWithDataTable;

    public string $only = '';

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::query()->when($this->only !== '', fn ($query) => $query->where('title', $this->only)))
            ->column(TextColumn::make('title'))
            ->exportable(fn ($config) => $config->async(1)->withMountState(['only']));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class CountingExportPostsTable extends Component
{
    use InteractsWithDataTable;

    public static int $rowsRead = 0;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title')->exportUsing(function (mixed $value): mixed {
                static::$rowsRead++;

                return $value;
            }))
            ->exportable();
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
