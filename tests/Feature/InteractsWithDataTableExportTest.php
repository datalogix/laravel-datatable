<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Http\DataTableDownloadController;
use Datalogix\DataTable\Jobs\ExportDataTableJob;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Tests\Fixtures\FlatNamePostsTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsExportAsyncTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableExportUnauthorized;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithoutExport;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Query\Grammars\SqlServerGrammar;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Component;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use LogicException;
use Ramsey\Uuid\Uuid;
use RuntimeException;

uses(TestCase::class);

beforeEach(function () {
    // Exports written in the request land on the export disk: kept off testbench's own storage.
    Storage::fake('local');
});

test('preparing the export only lists columns the configuration allows', function () {
    Livewire::test(ExportRestrictedPostsTable::class)
        ->call('prepareDataTableExport', 'posts')
        ->assertSet('dataTableExportColumns', ['title'])
        ->assertSet('dataTableExportFormat', 'csv');
});

test('preparing the export ticks the columns the user sees in their order', function () {
    Livewire::test(PostsTable::class)
        ->call('prepareDataTableExport', 'posts', null, ['slug', 'title'])
        ->assertSet('dataTableExportColumns', ['slug', 'title'])
        ->assertSet('dataTableExportColumnOrder', ['slug', 'title']);
});

test('a column the user hid is offered unticked after the visible ones', function () {
    Livewire::test(PostsTable::class)
        ->call('prepareDataTableExport', 'posts', null, ['slug'])
        ->assertSet('dataTableExportColumns', ['slug'])
        ->assertSet('dataTableExportColumnOrder', ['slug', 'title']);
});

test('the layout from the client only counts exportable columns', function () {
    Livewire::test(ExportRestrictedPostsTable::class)
        ->call('prepareDataTableExport', 'posts', null, ['slug', 'secret', 42, 'title'])
        ->assertSet('dataTableExportColumns', ['title'])
        ->assertSet('dataTableExportColumnOrder', ['title']);
});

test('the modal lists the columns in the order prepared', function () {
    $test = Livewire::test(PostsTable::class)->call('prepareDataTableExport', 'posts', null, ['slug', 'title']);

    expect(array_map(
        fn ($column) => $column->getName(),
        $test->instance()->dataTableExportColumnsInOrder($test->instance()->posts()),
    ))->toBe(['slug', 'title']);
});

test('the csv columns come in the order they are sent', function () {
    Post::create(['title' => 'Hello', 'slug' => 'hello']);

    $test = Livewire::test(PostsTable::class)->call('exportDataTable', 'posts', 'csv', null, ['slug', 'title'], ',');

    expect(downloadedLines($test))->toBe(['Slug,Title', 'hello,Hello']);
});

test('preparing the export is forbidden when not authorized', function () {
    Livewire::test(PostsTableExportUnauthorized::class)
        ->call('prepareDataTableExport', 'posts')
        ->assertForbidden();
});

test('available export format options returns the expected label map', function () {
    $test = Livewire::test(PostsTable::class);

    $options = $test->instance()->availableDataTableExportFormatOptions();

    expect($options)->toBe(['csv' => 'CSV', 'xlsx' => 'XLSX']);
});

test('refreshing the export status without an active id is a no op', function () {
    Livewire::test(PostsTable::class)
        ->call('refreshDataTableExportStatus')
        ->assertSet('dataTableExportJobs', []);
});

test('refreshing the export status pulls the current status for the active id', function () {
    [$test, $exportId] = startAsyncExport();

    DataTableStatusStore::finish('export', $exportId, ['path' => 'foo.csv']);

    $test->call('refreshDataTableExportStatus')
        ->assertSet('dataTableExportJobs.posts.status', ['status' => 'finished', 'path' => 'foo.csv']);
});

test('downloading the export without a finished export throws a logic exception', function () {
    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('No finished export is available for download.');

    Livewire::test(PostsTable::class)
        ->call('downloadDataTableExport', 'posts');
});

test('downloading a finished export sends the browser to it and forgets the job', function () {
    Storage::fake('local');
    Storage::disk('local')->put('datatable-exports/export.csv', "title\nHello\n");

    [$test, $exportId] = startAsyncExport();

    DataTableStatusStore::finish('export', $exportId, [
        'path' => 'datatable-exports/export.csv',
        'filename' => 'export.csv',
    ]);

    $test->call('refreshDataTableExportStatus');
    $test->call('downloadDataTableExport', 'posts');

    $test->assertSet('dataTableExportJobs', []);

    $url = $test->effects['redirect'];

    $this->assertStringContainsString('/datatable/download/export/'.$exportId.'?expires=', $url);
    expect($this->get($url)->assertDownload('export.csv')->streamedContent())->toBe("title\nHello\n");
    $this->get($url)->assertNotFound();

    // Without the signature, or another job's, the route refuses.
    $this->get('/datatable/download/export/'.$exportId)->assertForbidden();
});

test('the export modal polls while the export runs', function () {
    [$test] = startAsyncExport();

    $this->assertStringContainsString("this.\$wire.pollDataTableExportStatus('posts')", html_entity_decode($test->html(), ENT_QUOTES));
    $this->assertStringContainsString('Preparing your export in the background...', $test->html());
});

test('polling a running export reports its progress without rendering the table', function () {
    [$test, $exportId] = startAsyncExport();

    DataTableStatusStore::update('export', $exportId, ['processed' => 1500]);
    $test->call('pollDataTableExportStatus', 'posts');

    expect($test->effects['returns'][0] ?? null)->toBe(['status' => 'processing', 'message' => '1,500 rows exported so far...'])
        ->and($test->effects)->not->toHaveKey('html');

    DataTableStatusStore::finish('export', $exportId, ['path' => 'foo.csv']);
    $test->call('pollDataTableExportStatus', 'posts');

    expect($test->effects['returns'][0]['status'])->toBe('finished')
        ->and($test->get('dataTableExportJobs.posts.status.status'))->toBe('finished');

    $test->call('resetDataTableExport', 'posts')->call('pollDataTableExportStatus', 'posts');

    expect($test->effects['returns'][0]['status'])->toBeNull();
});

test('the export modal stops polling once the export finished or failed', function () {
    [$test, $exportId] = startAsyncExport();

    DataTableStatusStore::finish('export', $exportId, ['path' => 'foo.csv']);
    $test->call('refreshDataTableExportStatus');

    $this->assertStringNotContainsString('pollDataTableExportStatus', $test->html());

    DataTableStatusStore::fail('export', $exportId);
    $test->call('refreshDataTableExportStatus');

    $this->assertStringNotContainsString('pollDataTableExportStatus', $test->html());
});

test('resetting the export clears the id and status', function () {
    [$test] = startAsyncExport();

    $test->call('refreshDataTableExportStatus')
        ->assertSet('dataTableExportJobs.posts.status', ['status' => 'processing'])
        ->call('resetDataTableExport')
        ->assertSet('dataTableExportJobs', []);
});

test('exporting more selected records than the limit is refused', function () {
    config(['datatable.max_selection' => 2]);

    $ids = collect(['A', 'B', 'C'])->map(fn ($title) => Post::create(['title' => $title])->id)->all();

    Livewire::test(PostsTable::class)
        ->call('exportDataTable', 'posts', 'csv', $ids)
        ->assertStatus(422);
});

test('the selection limit can be turned off', function () {
    config(['datatable.max_selection' => null]);

    $ids = collect(['A', 'B', 'C'])->map(fn ($title) => Post::create(['title' => $title])->id)->all();

    $test = Livewire::test(PostsTable::class)->call('exportDataTable', 'posts', 'csv', $ids, ['title']);

    expect(substr_count($this->followDownload($test)->streamedContent(), "\n") - 1)->toBe(3);
});

test('the export modal only offers the columns that are exported', function () {
    // Two columns, "slug" left out by except(): a single option.
    $names = fn (Testable $test) => array_map(
        fn ($column) => $column->getName(),
        $test->instance()->dataTableExportColumnsInOrder($test->instance()->posts()),
    );

    expect($names(Livewire::test(ExportRestrictedPostsTable::class)))->toBe(['title']);
    expect($names(Livewire::test(PostsTable::class)))->toBe(['title', 'slug']);

    // One group for the list, so a refused export shows its error once, under it.
    expect(substr_count(Livewire::test(PostsTable::class)->html(), 'wire:model="dataTableExportColumns"'))->toBe(1);
});

test('preparing the export preselects the separator of the locale', function () {
    Livewire::test(PostsTable::class)->call('prepareDataTableExport', 'posts')->assertSet('dataTableExportDelimiter', ',');

    app()->setLocale('pt_BR');

    Livewire::test(PostsTable::class)->call('prepareDataTableExport', 'posts')->assertSet('dataTableExportDelimiter', ';');
});

test('the csv is written with the separator the user picked', function () {
    Post::create(['title' => 'Hello', 'slug' => 'hello']);

    $semicolon = Livewire::test(PostsTable::class)->call('exportDataTable', 'posts', 'csv', null, ['title', 'slug'], ';');
    $unknown = Livewire::test(PostsTable::class)->call('exportDataTable', 'posts', 'csv', null, ['title', 'slug'], '|');

    $this->assertStringContainsString('Hello;hello', $this->followDownload($semicolon)->streamedContent());

    // Only "," and ";" can be picked: anything else is the default.
    $this->assertStringContainsString('Hello,hello', $this->followDownload($unknown)->streamedContent());
});

test('the separator is only offered for a csv', function () {
    $test = Livewire::test(PostsTable::class)->call('prepareDataTableExport', 'posts');

    $this->assertStringContainsString('wire:model.live="dataTableExportDelimiter"', $test->html());
    $this->assertStringNotContainsString('wire:model.live="dataTableExportDelimiter"', $test->set('dataTableExportFormat', 'xlsx')->html());
});

test('the separator options are translated', function () {
    app()->setLocale('pt_BR');

    $options = Livewire::test(PostsTable::class)->instance()->availableDataTableExportDelimiterOptions();

    expect(array_keys($options))->toBe([',', ';']);
    expect($options[','])->toBe('Vírgula (,)');
});

test('the client cannot point the export at another one or overwrite its status', function (string $property, mixed $value) {
    $this->expectException(CannotUpdateLockedPropertyException::class);

    Livewire::test(PostsTable::class)->set($property, $value);
})->with('lockedExportJobUpdates');

dataset('lockedExportJobUpdates', fn () => [
    'export id' => ['dataTableExportJobs.posts.id', 'someone-elses-export'],
    'export status' => ['dataTableExportJobs', ['posts' => ['id' => 'x', 'status' => ['status' => 'finished']]]],
]);

test('a table with an empty name is exported under its key rather than a nameless file', function () {
    Carbon::setTestNow(Carbon::create(2026, 9, 23, 10, 30, 0));

    try {
        $test = Livewire::test(FlatNamePostsTable::class)->call('exportDataTable', 'flatTable', 'csv');

        $this->followDownload($test)->assertDownload('flattable-2026-09-23-103000.csv');
    } finally {
        Carbon::setTestNow();
    }
});

test('a configured separator other than comma or semicolon is offered and kept', function () {
    config(['datatable.export.csv.delimiter' => "\t"]);

    $test = Livewire::test(PostsTable::class)->call('prepareDataTableExport', 'posts');

    expect(array_keys($test->instance()->availableDataTableExportDelimiterOptions()))->toBe([',', ';', "\t"]);
    expect($test->instance()->availableDataTableExportDelimiterOptions()["\t"])->toBe('Tab');
    $test->assertSet('dataTableExportDelimiter', "\t");

    config(['datatable.export.csv.delimiter' => '#']);

    expect(Livewire::test(PostsTable::class)->instance()->availableDataTableExportDelimiterOptions()['#'])->toBe('Configured (#)');
});

test('opening the export reads the rows and layout the page set', function () {
    $post = Post::create(['title' => 'First']);

    Livewire::test(PostsTable::class)
        ->set('dataTableExportRecordKeys', [$post->id])
        ->set('dataTableExportColumnOrder', ['slug'])
        ->call('openDataTableExport', 'posts')
        ->assertSet('dataTableExportRecordKeys', [$post->id])
        ->assertSet('dataTableExportColumns', ['slug'])
        ->set('dataTableExportRecordKeys')
        ->set('dataTableExportColumnOrder', [])
        ->call('openDataTableExport', 'posts')
        ->assertSet('dataTableExportRecordKeys', null)
        ->assertSet('dataTableExportColumns', ['title', 'slug']);
});

test('downloading an export still running leaves the job alone', function () {
    [$test, $exportId] = startAsyncExport();

    $test->call('downloadDataTableExport', 'posts')
        ->assertNoRedirect()
        ->assertSet('dataTableExportJobs.posts.status', ['status' => 'processing']);

    expect(DataTableStatusStore::get('export', $exportId))->toBe(['status' => 'processing']);
    expect(DataTableStatusStore::update('export', $exportId, ['processed' => 1]))->toBeTrue();
});

test('an export without any exportable column is refused', function () {
    Post::create(['title' => 'Hello', 'slug' => 'hello']);

    Livewire::test(PostsTable::class)
        ->call('exportDataTable', 'posts', 'csv', null, [])
        ->assertHasErrors(['dataTableExportColumns' => 'Choose at least one column to export.'])
        ->assertNoRedirect()
        ->call('exportDataTable', 'posts', 'csv', null, ['secret', 42])
        ->assertHasErrors(['dataTableExportColumns' => 'Choose at least one column to export.'])
        ->assertNoRedirect();
});

test('an export refusal is cleared when the modal opens again', function () {
    Post::create(['title' => 'Hello', 'slug' => 'hello']);

    Livewire::test(PostsTable::class)
        ->set('dataTableExportColumns', [])
        ->call('runDataTableExport', 'posts')
        ->assertHasErrors('dataTableExportColumns')
        ->set('dataTableExportFormat', 'csv')
        ->assertHasErrors('dataTableExportColumns')
        ->call('openDataTableExport', 'posts')
        ->assertHasNoErrors('dataTableExportColumns');
});

test('a tampered column order that is not column names is ignored', function () {
    $test = Livewire::test(PostsTable::class)
        ->call('prepareDataTableExport', 'posts', null, ['slug', 'title'])
        ->set('dataTableExportColumnOrder', [['slug'], 'slug']);

    expect(array_map(
        fn ($column) => $column->getName(),
        $test->instance()->dataTableExportColumnsInOrder($test->instance()->posts()),
    ))->toBe(['slug', 'title']);
});

test('a differently cased table key is refused', function () {
    Bus::fake();
    Post::create(['title' => 'First post']);

    try {
        Livewire::test(PostsExportAsyncTable::class)->call('exportDataTable', 'POSTS', 'csv');
        $this->fail('A differently cased table key was accepted.');
    } catch (LogicException $exception) {
        expect($exception->getMessage())->toBe('Data table [POSTS] is not defined on the component.');
    }

    Bus::assertNotDispatched(ExportDataTableJob::class);
});

test('exporting with an unsupported format throws an invalid argument exception', function () {
    Post::create(['title' => 'First post']);

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('Unsupported export format [bogus-format]. Supported formats: csv, xlsx.');

    Livewire::test(PostsTable::class)
        ->call('exportDataTable', 'posts', 'bogus-format');
});

test('exporting is forbidden server side when not authorized', function () {
    Livewire::test(PostsTableExportUnauthorized::class)
        ->call('exportDataTable', 'posts', 'csv')
        ->assertForbidden();
});

test('exporting a table that was never made exportable throws a logic exception', function () {
    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('Data table [posts] is not exportable.');

    Livewire::test(PostsTableWithoutExport::class)
        ->call('exportDataTable', 'posts', 'csv');
});

test('exporting as xlsx returns a downloadable binary response', function () {
    Post::create(['title' => 'First post']);

    $test = Livewire::test(PostsTable::class)
        ->call('exportDataTable', 'posts', 'xlsx')
        ->assertOk();
    $response = $this->followDownload($test);

    expect($response->headers->get('content-disposition'))->toEndWith('.xlsx');

    // A zip archive, as every XLSX file is.
    expect($response->streamedContent())->toStartWith('PK');
});

test('a failure while writing the xlsx export cleans up the temporary file and rethrows', function () {
    Post::create(['title' => 'First post']);

    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage('boom');

    Livewire::test(ExportThrowingPostsTable::class)
        ->call('exportDataTable', 'posts', 'xlsx');
});

test('refreshing a table without a background export changes nothing', function () {
    [$test] = startAsyncExport();

    $test->call('refreshDataTableExportStatus', 'missing')
        ->assertSet('dataTableExportJobs.posts.status', null);
});

test('the download url is relative and works whatever scheme urls are forced to', function () {
    Post::create(['title' => 'Hello']);

    $test = Livewire::test(PostsTable::class)->call('exportDataTable', 'posts', 'csv', null, ['title']);
    $url = $test->effects['redirect'];

    expect($url)->toStartWith('/datatable/download/export/');

    // Behind a proxy that isn't trusted the app builds https URLs, while the request arrives over http.
    URL::forceScheme('https');

    $this->get($url)->assertOk();
});

test('only whoever started the export can download it', function () {
    $this->actingAs(new class extends User
    {
        protected $attributes = ['id' => 1];
    });
    Post::create(['title' => 'Hello']);

    $url = Livewire::test(PostsTable::class)->call('exportDataTable', 'posts', 'csv', null, ['title'])->effects['redirect'];

    $this->actingAs(new class extends User
    {
        protected $attributes = ['id' => 2];
    });

    $this->get($url)->assertForbidden();
});

test('a finished export whose file or status is gone says so instead of failing', function () {
    Storage::fake('local');
    [$test, $exportId] = startAsyncExport();

    DataTableStatusStore::finish('export', $exportId, ['path' => 'datatable-exports/pruned.csv', 'filename' => 'x.csv']);

    $test->call('refreshDataTableExportStatus')
        ->call('downloadDataTableExport', 'posts')
        ->assertSet('dataTableExportJobs.posts.status.status', 'failed')
        ->assertSet('dataTableExportJobs.posts.status.message', ['The export file is no longer available. Start the export again.', []]);

    $this->assertArrayNotHasKey('redirect', $test->effects);
});

test('a download url whose file is gone leaves the status for another try', function () {
    Storage::fake('local');
    DataTableStatusStore::start('export', 'gone', queued: false);
    DataTableStatusStore::finish('export', 'gone', ['path' => 'datatable-exports/gone.csv']);

    $this->get(DataTableDownloadController::url('export', 'gone'))->assertNotFound();

    expect(DataTableStatusStore::get('export', 'gone')['status'])->toBe('finished');
});

test('reopening the modal shows the export as it is now', function () {
    [$test, $exportId] = startAsyncExport();

    DataTableStatusStore::finish('export', $exportId, ['path' => 'x.csv']);
    $test->call('refreshDataTableExportStatus');
    DataTableStatusStore::forget('export', $exportId);

    $test->call('openDataTableExport', 'posts')
        ->assertSet('dataTableExportJobs.posts.status.status', 'failed');
});

test('the modal button exports with what was picked in the modal', function () {
    Post::create(['title' => 'Hello', 'slug' => 'hello']);

    $test = Livewire::test(PostsTable::class)
        ->call('prepareDataTableExport', 'posts', null, ['slug', 'title'])
        ->set('dataTableExportColumns', ['title', 'slug'])
        ->set('dataTableExportDelimiter', ';')
        ->call('runDataTableExport', 'posts');

    // In the order of the modal's list (the user's layout), with the separator picked.
    expect(downloadedLines($test))->toBe(['Slug;Title', 'hello;Hello']);
});

test('the download url keeps the base path of an app served from a subdirectory', function () {
    $server = ['SCRIPT_FILENAME' => '/var/www/public/index.php', 'SCRIPT_NAME' => '/app/index.php'];
    $request = Request::create('http://localhost/app/livewire/update', 'POST', server: $server);
    $this->app->instance('request', $request);
    URL::setRequest($request);

    $url = DataTableDownloadController::url('export', 'abc');

    expect($url)->toStartWith('/app/datatable/download/export/abc?');
    expect(URL::hasValidSignature(Request::create('http://localhost'.$url, server: $server), absolute: false))->toBeTrue();
});

test('an export that fails in the request leaves neither a status nor a file', function () {
    Post::create(['title' => 'First post']);
    Str::createUuidsUsing(fn () => Uuid::fromString('00000000-0000-4000-8000-000000000001'));

    try {
        Livewire::test(ExportThrowingPostsTable::class)->call('exportDataTable', 'posts', 'csv');
        $this->fail('The failure was swallowed.');
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('boom');
    } finally {
        Str::createUuidsNormally();
    }

    expect(DataTableStatusStore::get('export', '00000000-0000-4000-8000-000000000001'))->toBeNull();
    Storage::disk('local')->assertMissing('datatable-exports/00000000-0000-4000-8000-000000000001.csv');
});

test('the modal button leaves out the columns unticked in the modal', function () {
    Post::create(['title' => 'Hello', 'slug' => 'hello']);

    $test = Livewire::test(PostsTable::class)
        ->call('prepareDataTableExport', 'posts', null, ['slug', 'title'])
        ->set('dataTableExportColumns', ['title'])
        ->set('dataTableExportDelimiter', ',')
        ->call('runDataTableExport', 'posts');

    expect(downloadedLines($test))->toBe(['Title', 'Hello']);
});

test('the modal button exports in the format picked in the modal', function () {
    Post::create(['title' => 'Hello']);

    $test = Livewire::test(PostsTable::class)
        ->call('prepareDataTableExport', 'posts')
        ->set('dataTableExportFormat', 'xlsx')
        ->call('runDataTableExport', 'posts');

    expect($this->followDownload($test)->headers->get('content-disposition'))->toEndWith('.xlsx');
});

test('an export in the request lists the rows the table shows in its order', function () {
    foreach (['Banana', 'Apple', 'Cherry', 'Other'] as $title) {
        Post::create(['title' => $title]);
    }

    $test = Livewire::test(SearchableExportPostsTable::class)
        ->set('dataTableStates.posts.search', 'a')
        ->call('sortDataTableBy', 'posts', 'title')
        ->call('exportDataTable', 'posts', 'csv', null, ['title']);

    expect(downloadedLines($test))->toBe(['Title', 'Apple', 'Banana']);
});

test('only the rows the table lists count toward the background threshold', function () {
    Bus::fake();

    foreach (['Apple', 'Banana', 'Cherry'] as $title) {
        Post::create(['title' => $title]);
    }

    Livewire::test(SearchableExportPostsTable::class)
        ->set('dataTableStates.posts.search', 'Apple')
        ->call('exportDataTable', 'posts', 'csv', null, ['title'])
        ->assertSet('dataTableExportJobs', []);

    Bus::assertNotDispatched(ExportDataTableJob::class);
});

test('the background threshold is checked without counting every row or sorting them', function () {
    Bus::fake();
    $this->createPosts(3);
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = strtolower($query->sql);
    });

    Livewire::test(SearchableExportPostsTable::class)
        ->call('sortDataTableBy', 'posts', 'title')
        ->call('exportDataTable', 'posts', 'csv', null, ['title']);

    $check = collect($queries)->first(fn ($sql) => str_starts_with($sql, 'select exists'));

    expect($check)->not->toBeNull()
        ->and($check)->not->toContain('order by')
        ->and($check)->not->toContain('count(')
        ->and($check)->toContain('limit 1 offset 2');
    Bus::assertDispatched(ExportDataTableJob::class);
});

test('a distinct table is checked against the threshold as a subquery, which SQL Server reads row by row too', function () {
    foreach (['A', 'A', 'B'] as $title) {
        Post::create(['title' => $title]);
    }

    $component = new SearchableExportPostsTable;
    $threshold = fn (int $threshold) => \Closure::bind(fn () => $this->dataTableExportThresholdQuery(Post::query()->select('title')->distinct()->orderBy('title'), $threshold), $component, $component::class)();

    expect($threshold(2)->exists())->toBeTrue()
        ->and($threshold(3)->exists())->toBeFalse();

    $this->withQueryGrammar(SqlServerGrammar::class, function () use ($threshold) {
        $query = $threshold(2);

        expect($query->getGrammar()->compileExists($query))->toStartWith('select 1 [exists] from (select distinct [title] from [posts]) as [datatable_rows]');
    });
});

test('one row under the background threshold still exports in the request', function () {
    Bus::fake();
    $this->createPosts(2);

    $test = Livewire::test(SearchableExportPostsTable::class)->call('exportDataTable', 'posts', 'csv', null, ['title']);

    Bus::assertNotDispatched(ExportDataTableJob::class);
    expect(downloadedLines($test))->toBe(['Title', '"Post 1"', '"Post 2"']);
});

test('a column list with something other than names exports only the names', function () {
    Post::create(['title' => 'Hello', 'slug' => 'hello']);

    $test = Livewire::test(PostsTable::class)->call('exportDataTable', 'posts', 'csv', null, [['slug'], 'title'], ',');

    expect(downloadedLines($test))->toBe(['Title', 'Hello']);
});

test('a column left out of the export is not written even when the client asks for it', function () {
    Post::create(['title' => 'Hello', 'slug' => 'hello']);

    $test = Livewire::test(ExportRestrictedPostsTable::class)->call('exportDataTable', 'posts', 'csv', null, ['slug', 'title'], ',');

    expect(downloadedLines($test))->toBe(['Title', 'Hello']);
});

test('a layout entry that is not a name is dropped without an error', function () {
    Livewire::test(PostsTable::class)
        ->call('prepareDataTableExport', 'posts', null, [['slug'], 'title'])
        ->assertSet('dataTableExportColumns', ['title'])
        ->assertSet('dataTableExportColumnOrder', ['title', 'slug']);
});

test('a column order naming columns that are not exported is ignored by the modal', function () {
    $test = Livewire::test(ExportRestrictedPostsTable::class)
        ->set('dataTableExportColumnOrder', ['secret', 'slug', 'title']);

    expect(array_map(
        fn ($column) => $column->getName(),
        $test->instance()->dataTableExportColumnsInOrder($test->instance()->posts()),
    ))->toBe(['title']);
});

test('a table that is not exportable offers no column to export', function () {
    $test = Livewire::test(PostsTableWithoutExport::class);

    expect($test->instance()->dataTableExportColumnsInOrder($test->instance()->posts()))->toBe([]);
});

test('a finished export without a file path is not offered for download', function () {
    [$test, $exportId] = startAsyncExport();

    DataTableStatusStore::finish('export', $exportId, ['filename' => 'x.csv']);

    $test->call('downloadDataTableExport', 'posts')
        ->assertNoRedirect()
        ->assertSet('dataTableExportJobs.posts.status.status', 'failed');
});

test('a finished export whose file is gone still says so when the modal opens again', function () {
    [$test, $exportId] = startAsyncExport();

    DataTableStatusStore::finish('export', $exportId, ['path' => 'datatable-exports/pruned.csv', 'filename' => 'x.csv']);

    $test->call('downloadDataTableExport', 'posts')
        ->call('openDataTableExport', 'posts')
        ->assertSet('dataTableExportJobs.posts.status.status', 'failed');

    expect(DataTableStatusStore::get('export', $exportId)['status'])->toBe('failed');
});

test('a finished export is looked for on the disk it was written to', function () {
    Storage::fake('archive');
    Storage::disk('archive')->put('datatable-exports/done.csv', "title\n");
    [$test, $exportId] = startAsyncExport();

    DataTableStatusStore::finish('export', $exportId, ['disk' => 'archive', 'path' => 'datatable-exports/done.csv', 'filename' => 'done.csv']);

    $test->call('downloadDataTableExport', 'posts')->assertSet('dataTableExportJobs', []);

    expect($test->effects)->toHaveKey('redirect');
});

test('the format is read whatever its case', function () {
    Post::create(['title' => 'Hello']);

    $test = Livewire::test(PostsTable::class)->call('exportDataTable', 'posts', 'CSV', null, ['title']);
    $response = $this->followDownload($test);

    expect($response->headers->get('content-disposition'))->toEndWith('.csv');
    $this->assertStringContainsString('Hello', $response->streamedContent());
});

test('an unsupported format never reaches the queue', function () {
    Bus::fake();
    Post::create(['title' => 'First post']);

    try {
        Livewire::test(PostsExportAsyncTable::class)->call('exportDataTable', 'posts', 'bogus-format');
        $this->fail('An unsupported format was accepted.');
    } catch (InvalidArgumentException $exception) {
        expect($exception->getMessage())->toStartWith('Unsupported export format [bogus-format].');
    }

    Bus::assertNotDispatched(ExportDataTableJob::class);
});

test('the file is named after the table name rather than its key', function () {
    Carbon::setTestNow(Carbon::create(2026, 9, 23, 10, 30, 0));

    try {
        $test = Livewire::test(NamedExportPostsTable::class)->call('exportDataTable', 'posts', 'csv');

        $this->followDownload($test)->assertDownload('blog-archive-2026-09-23-103000.csv');
    } finally {
        Carbon::setTestNow();
    }
});

test('a value that reads as a formula is exported as text', function () {
    Post::create(['title' => '=1+1']);

    $test = Livewire::test(PostsTable::class)->call('exportDataTable', 'posts', 'csv', null, ['title'], ',');

    expect(downloadedLines($test))->toBe(['Title', "'=1+1"]);
});

test('exporting dispatches the job with the livewire component name not the raw class', function () {
    Bus::fake();

    Post::create(['title' => 'First post', 'slug' => 'first-post']);

    $test = Livewire::test(PostsExportAsyncTable::class)
        ->call('exportDataTable', 'posts', 'csv');

    $expectedName = $test->instance()->getName();

    Bus::assertDispatched(ExportDataTableJob::class, fn (ExportDataTableJob $job) => $job->componentName === $expectedName
        && $job->componentName !== PostsExportAsyncTable::class);
});

test('exporting through the live component actually completes the queued job', function () {
    Post::create(['title' => 'First post', 'slug' => 'first-post']);

    $test = Livewire::test(PostsExportAsyncTable::class)
        ->call('exportDataTable', 'posts', 'csv');

    $exportId = $test->get('dataTableExportJobs.posts.id');

    expect($exportId)->not->toBeNull();
    expect(DataTableStatusStore::get('export', $exportId)['status'] ?? null)->toBe('finished');
});

/**
 * The export id is locked, so it can only come from the server: an async export sets it.
 *
 * @return array{0: Testable, 1: string}
 */
function startAsyncExport(): array
{
    Bus::fake();
    Post::create(['title' => 'First post']);

    $test = Livewire::test(PostsExportAsyncTable::class)
        ->call('exportDataTable', 'posts', 'csv');

    return [$test, $test->get('dataTableExportJobs.posts.id')];
}

/**
 * The lines of the CSV file a Livewire export call sent the browser to, without its BOM and last line break.
 *
 * @return array<int, string>
 */
function downloadedLines(Testable $test): array
{
    return preg_split('/\R/', trim(ltrim(test()->followDownload($test)->streamedContent(), "\u{FEFF}")));
}

class ExportRestrictedPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'))
            ->exportable(fn ($config) => $config->except(['slug']));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class ExportThrowingPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title')->exportUsing(function () {
                throw new RuntimeException('boom');
            }))
            ->exportable();
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class SearchableExportPostsTable extends Component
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

class NamedExportPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make(name: 'Blog Archive')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->exportable();
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
