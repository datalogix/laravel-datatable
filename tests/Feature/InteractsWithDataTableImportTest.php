<?php

namespace Datalogix\DataTable\Tests\Feature;

use Closure;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Jobs\ImportDataTableJob;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableImportUnauthorized;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithoutImport;
use Datalogix\DataTable\Tests\Fixtures\TwoExportableImportableTables;
use Datalogix\DataTable\Tests\Support\OverrideFlags;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Exception;
use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use League\Csv\Reader;
use League\Csv\Writer;
use Livewire\Component;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Livewire\Wireable;
use LogicException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

uses(TestCase::class);

/**
 * The HTML $render returns with the tk: tags rendered with their attributes evaluated (RendersTallKitStubs),
 * for one test only: using the trait would clear the compiled views around every test of this file.
 */
function withTallKitStubs(Closure $render): string
{
    $stubs = new class
    {
        use RendersTallKitStubs {
            setUpRendersTallKitStubs as public;
            tearDownRendersTallKitStubs as public;
        }
    };

    $stubs->setUpRendersTallKitStubs();

    try {
        return $render();
    } finally {
        $stubs->tearDownRendersTallKitStubs();
    }
}

test('when a header could match multiple fields the field processed first wins', function (string $titleLabel, array $translations, string $header) {
    Lang::addLines($translations, 'en');
    app()->setLocale('en');

    Livewire::test(ImportPriorityPostsTable::class, ['titleLabel' => $titleLabel])
        ->set('dataTableImportFile', File::createWithContent('posts.csv', "{$header}\nvalue\n"))
        ->call('prepareDataTableImport', 'posts')
        ->assertSet('dataTableImportMapping', ['title']);
})->with('headersMatchingTwoFields');

dataset('headersMatchingTwoFields', fn () => [
    // The title's label, and the slug's name as translated.
    'a translated field name' => ['Common Header', ['*.slug' => 'Common Header'], 'Common Header'],
    // The title's label, and the slug's own name: the title is still processed first.
    'a field name' => ['Slug', [], 'Slug'],
]);

test('normalizing text ignores separators and extra whitespace', function () {
    Livewire::test(ImportNormalizationPostsTable::class)
        ->set('dataTableImportFile', File::createWithContent(
            'posts.csv',
            "Is_Admin,is-admin,is.admin,  IS   ADMIN  \n1,1,1,1\n"
        ))
        ->call('prepareDataTableImport', 'posts')
        ->assertSet('dataTableImportMapping', ['is_admin', 'is_admin', 'is_admin', 'is_admin']);
});

test('the import header is unfiltered when the table has no primary key resolver', function () {
    Livewire::test(ImportNoPrimaryKeyPostsTable::class)
        ->set('dataTableImportFile', File::createWithContent('posts.csv', "Id,Title\n1,Hello\n"))
        ->call('prepareDataTableImport', 'posts')
        ->assertSet('dataTableImportHeader', ['Id', 'Title']);
});

test('a csv file read as plain text is accepted', function () {
    // What finfo calls a CSV separated by ";" with a BOM: the file this package exports for pt_BR.
    $file = File::createWithContent('export.csv', "\xEF\xBB\xBFtitle;slug\nHello;hello\n")->mimeType('text/plain');

    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', $file)
        ->call('prepareDataTableImport', 'posts')
        ->assertHasNoErrors()
        ->assertSet('dataTableImportHeader', ['title', 'slug']);
});

test('a file named like a csv but holding something else is refused', function () {
    $file = File::createWithContent('photo.csv', 'not really')->mimeType('image/png');

    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', $file)
        ->call('prepareDataTableImport', 'posts')
        ->assertHasErrors('dataTableImportFile');
});

test('the translated header an export writes is matched back to its field', function () {
    Lang::addLines(['*.Título' => 'Título do post'], 'pt_BR');
    app()->setLocale('pt_BR');

    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', File::createWithContent('posts.csv', "Título do post\nHello\n"))
        ->call('prepareDataTableImport', 'posts')
        ->assertSet('dataTableImportMapping', ['title']);
});

test('an empty csv file is reported under the file field', function () {
    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', File::createWithContent('broken.csv', ''))
        ->call('prepareDataTableImport', 'posts')
        ->assertHasErrors(['dataTableImportFile' => 'The file could not be read as a valid CSV file.'])
        ->assertSet('dataTableImportHeader', []);
});

test('a file with only blank headers is reported under the file field', function () {
    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', File::createWithContent('blank.csv', ",,\n"))
        ->call('prepareDataTableImport', 'posts')
        ->assertHasErrors(['dataTableImportFile' => 'The file could not be read as a valid CSV file.']);
});

test('downloading import errors without a report throws a logic exception', function () {
    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('No import error report is available for this data table.');

    Livewire::test(PostsTable::class)
        ->call('downloadDataTableImportErrors', 'posts');
});

test('downloading import errors sends the browser to the report when one is available', function () {
    Storage::fake('local');
    Storage::disk('local')->put('datatable-imports/errors.csv', "row,errors\n1,failed\n");

    [$test, $importId] = importStartImport();

    DataTableStatusStore::finish('import', $importId, [
        'processed' => 2,
        'errorCount' => 1,
        'errorReportPath' => 'datatable-imports/errors.csv',
        'errorReportDisk' => 'local',
    ]);

    $test->call('refreshDataTableImportStatus')->call('downloadDataTableImportErrors', 'posts');

    // The page is sent to a signed URL that streams the report.
    $response = $this->get($test->effects['redirect'])->assertDownload('import-errors.csv');

    expect($response->streamedContent())->toBe("row,errors\n1,failed\n");
});

test('the import error report is handed out once and then deleted', function () {
    Storage::fake('local');
    Storage::disk('local')->put('datatable-imports/errors.csv', "row,errors\n1,failed\n");

    [$test, $importId] = importStartImport();

    DataTableStatusStore::finish('import', $importId, [
        'processed' => 2,
        'errorCount' => 1,
        'errorReportPath' => 'datatable-imports/errors.csv',
        'errorReportDisk' => 'local',
    ]);

    $test->call('refreshDataTableImportStatus')
        ->call('downloadDataTableImportErrors', 'posts');

    $url = $test->effects['redirect'];
    $this->get($url)->streamedContent();

    Storage::disk('local')->assertMissing('datatable-imports/errors.csv');

    // The URL hands the report out once.
    $this->get($url)->assertNotFound();

    // The result summary stays; only the report's path goes, which also hides the download button.
    $expected = ['status' => 'finished', 'processed' => 2, 'errorCount' => 1];
    $test->assertSet('dataTableImportJobs.posts.status', $expected);
    expect(DataTableStatusStore::get('import', $importId))->toBe($expected);

    // Asked again (a double click), the modal shows the result again instead of an error.
    $test->call('downloadDataTableImportErrors', 'posts')
        ->assertNoRedirect()
        ->assertSet('dataTableImportJobs.posts.status', $expected);
});

test('the import is forbidden server side when not authorized', function (string $action) {
    Livewire::test(PostsTableImportUnauthorized::class)
        ->call($action, 'posts')
        ->assertForbidden();
})->with('importActions');

dataset('importActions', fn () => [
    'opening it' => ['openDataTableImport'],
    'preparing it' => ['prepareDataTableImport'],
    'running it' => ['runDataTableImport'],
]);

test('preparing the import for a table that was never made importable throws a logic exception', function () {
    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('Data table [posts] is not importable.');

    Livewire::test(PostsTableWithoutImport::class)
        ->call('prepareDataTableImport', 'posts');
});

test('resetting the import clears every transient property', function () {
    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "Title\nHello\n"))
        ->call('prepareDataTableImport', 'posts')
        ->assertSet('dataTableImportHeader', ['Title'])
        ->call('resetDataTableImport')
        ->assertSet('dataTableImportFile', null)
        ->assertSet('dataTableImportHeader', [])
        ->assertSet('dataTableImportFields', [])
        ->assertSet('dataTableImportMapping', [])
        ->assertSet('dataTableImportTable', null);

    [$test] = importStartImport();

    $test->call('refreshDataTableImportStatus')
        ->assertSet('dataTableImportJobs.posts.status', ['status' => 'processing'])
        ->call('resetDataTableImport')
        ->assertSet('dataTableImportFile', null)
        ->assertSet('dataTableImportHeader', [])
        ->assertSet('dataTableImportFields', [])
        ->assertSet('dataTableImportMapping', [])
        ->assertSet('dataTableImportJobs', []);
});

test('a header with a dot is mapped by its position and reaches the import by its name', function () {
    Bus::fake();

    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', File::createWithContent('posts.csv', "Título,Obs.,Qtd.\nOlá,x,1\n"))
        ->call('prepareDataTableImport', 'posts')
        ->assertSet('dataTableImportMapping', ['title', '', ''])
        // The select of the second column, as the browser sends it.
        ->set('dataTableImportMapping.1', 'slug')
        ->assertSet('dataTableImportMapping', ['title', 'slug', ''])
        ->call('runDataTableImport', 'posts');

    Bus::assertDispatched(ImportDataTableJob::class, fn (ImportDataTableJob $job) => $job->columnMapping === ['Título' => 'title', 'Obs.' => 'slug', 'Qtd.' => '']);
});

test('a new file is refused while the tables import is still running', function () {
    Bus::fake();

    $test = Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', File::createWithContent('posts.csv', "title\nHello\n"))
        ->call('prepareDataTableImport', 'posts')
        ->call('runDataTableImport', 'posts');
    $importId = $test->get('dataTableImportJobs.posts.id');

    $test->set('dataTableImportFile', File::createWithContent('posts.csv', "title\nWorld\n"))
        ->call('prepareDataTableImport', 'posts')
        ->assertHasErrors(['dataTableImportFile' => 'An import of this table is still running. Wait for it to finish, or cancel it, before sending another file.'])
        ->assertSet('dataTableImportJobs.posts.id', $importId)
        ->assertSet('dataTableImportHeader', []);

    DataTableStatusStore::finish('import', $importId, []);

    $test->call('prepareDataTableImport', 'posts')
        ->assertSet('dataTableImportJobs', [])
        ->assertSet('dataTableImportHeader', ['title']);
});

test('the mapping selects are bound by position', function () {
    $html = Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', File::createWithContent('posts.csv', "Título,Obs.\nOlá,x\n"))
        ->call('prepareDataTableImport', 'posts')
        ->html();

    $this->assertStringContainsString('wire:model.live="dataTableImportMapping.1"', $html);
    $this->assertStringNotContainsString('dataTableImportMapping.Obs.', $html);
});

test('the mapping selects are named after their model so their errors show under them', function () {
    $html = withTallKitStubs(fn () => Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', File::createWithContent('posts.csv', "Título,Obs.\nOlá,x\n"))
        ->call('prepareDataTableImport', 'posts')
        ->html());

    $this->assertStringContainsString('name="dataTableImportMapping[1]"', $html);
});

test('the mapping selects show the file headers as written and escaped', function () {
    $html = withTallKitStubs(fn () => Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', File::createWithContent('posts.csv', "Actions,<b>x</b>\nOlá,x\n"))
        ->call('prepareDataTableImport', 'posts')
        ->html());

    // An HtmlString label skips the translations a plain one goes through ("Actions" would read "Ações").
    $this->assertStringContainsString('label:label="Actions"', $html);
    $this->assertStringContainsString('label:label="&lt;b&gt;x&lt;/b&gt;"', $html);
    $this->assertStringNotContainsString('<b>x</b>', $html);
});

test('the client cannot point the import id at another import', function () {
    $this->expectException(CannotUpdateLockedPropertyException::class);

    Livewire::test(PostsTable::class)->set('dataTableImportJobs.posts.id', 'someone-elses-import');
});

test('the client cannot overwrite the import status', function () {
    $this->expectException(CannotUpdateLockedPropertyException::class);

    Livewire::test(PostsTable::class)->set('dataTableImportJobs', ['posts' => ['id' => 'x', 'status' => ['status' => 'finished']]]);
});

test('running an import with no column matched is refused before anything is queued', function () {
    Bus::fake();

    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
        ->call('prepareDataTableImport', 'posts')
        ->set('dataTableImportMapping', [''])
        ->call('runDataTableImport', 'posts')
        ->assertHasErrors(['dataTableImportMapping'])
        ->assertSet('dataTableImportJobs', []);

    Bus::assertNotDispatched(ImportDataTableJob::class);
});

test('running an import with a required field unmatched is refused', function () {
    Bus::fake();

    $test = Livewire::test(ImportRequiredFieldsPostsTable::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title,other\nHello,x\n"))
        ->call('prepareDataTableImport', 'posts')
        ->set('dataTableImportMapping', ['title', ''])
        ->call('runDataTableImport', 'posts')
        ->assertHasErrors(['dataTableImportMapping'])
        ->assertSet('dataTableImportJobs', []);

    expect($test->errors()->first('dataTableImportMapping'))->toBe('Match a file column to each required field: Summary.');

    Bus::assertNotDispatched(ImportDataTableJob::class);
});

test('running an import with an upsert key unmatched is refused', function () {
    Bus::fake();

    $test = Livewire::test(ImportUpsertKeyPostsTable::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title,other\nHello,x\n"))
        ->call('prepareDataTableImport', 'posts')
        ->set('dataTableImportMapping', ['title', ''])
        ->call('runDataTableImport', 'posts')
        ->assertHasErrors(['dataTableImportMapping'])
        ->assertSet('dataTableImportJobs', []);

    expect($test->errors()->first('dataTableImportMapping'))->toBe('Match a file column to each required field: Slug.');

    Bus::assertNotDispatched(ImportDataTableJob::class);
});

test('an unmatched primary key does not hold up an upsert by it', function () {
    Bus::fake();

    Livewire::test(ImportByPrimaryKeyPostsTable::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
        ->call('prepareDataTableImport', 'posts')
        ->set('dataTableImportMapping', ['title'])
        ->call('runDataTableImport', 'posts')
        ->assertHasNoErrors();

    Bus::assertDispatched(ImportDataTableJob::class);
});

test('the fields a file must match are marked as required', function () {
    Livewire::test(ImportRequiredFieldsPostsTable::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title,other\nHello,x\n"))
        ->call('prepareDataTableImport', 'posts')
        ->assertSet('dataTableImportFields', [
            ['name' => 'title', 'label' => 'Title', 'required' => false],
            ['name' => 'slug', 'label' => 'Summary', 'required' => true],
        ]);
});

test('a file with two columns by one name is refused when it is sent', function () {
    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title,slug,title\nA,a,B\n"))
        ->call('prepareDataTableImport', 'posts')
        ->assertHasErrors(['dataTableImportFile'])
        ->assertSet('dataTableImportHeader', [])
        ->assertSet('dataTableImportTable', null);
});

test('a field matched twice is flagged as soon as the select changes', function () {
    $test = Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title,name,slug\nHello,Hi,hello\n"))
        ->call('prepareDataTableImport', 'posts')
        ->set('dataTableImportMapping.1', 'title')
        ->assertHasErrors(['dataTableImportMapping.0', 'dataTableImportMapping.1'])
        ->assertHasNoErrors(['dataTableImportMapping.2']);

    $test->set('dataTableImportMapping.1', '')
        ->assertHasNoErrors(['dataTableImportMapping.0', 'dataTableImportMapping.1']);
});

test('changing a select before any file was prepared checks nothing', function () {
    Livewire::test(PostsTable::class)
        ->set('dataTableImportMapping', ['title', 'title'])
        ->assertHasNoErrors();
});

test('running an import with a field matched twice flags both selects', function () {
    Bus::fake();

    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title,name,slug\nHello,Hi,hello\n"))
        ->call('prepareDataTableImport', 'posts')
        ->set('dataTableImportMapping', ['title', 'title', 'slug'])
        ->call('runDataTableImport', 'posts')
        ->assertHasErrors(['dataTableImportMapping.0', 'dataTableImportMapping.1'])
        ->assertHasNoErrors(['dataTableImportMapping.2'])
        ->assertSet('dataTableImportJobs', []);

    Bus::assertNotDispatched(ImportDataTableJob::class);
});

test('a rolled back import says nothing was imported', function () {
    [$test, $importId] = importStartImport();

    DataTableStatusStore::finish('import', $importId, ['processed' => 3, 'created' => 0, 'updated' => 0, 'errorCount' => 2, 'rolledBack' => true]);

    $test->call('refreshDataTableImportStatus')
        ->assertSee('Nothing was imported: 2 rows have errors.')
        ->assertDontSee('0 created');
});

test('polling a running import reports its progress without rendering the table', function () {
    [$test, $importId] = importStartImport();

    $test->assertSee('0 rows processed so far...');

    DataTableStatusStore::update('import', $importId, ['processed' => 1]);
    $test->call('pollDataTableImportStatus', 'posts');

    expect($test->effects['returns'][0] ?? null)->toBe(['status' => 'processing', 'message' => '1 row processed so far...'])
        ->and($test->effects)->not->toHaveKey('html');

    DataTableStatusStore::forget('import', $importId);
    $test->call('pollDataTableImportStatus', 'posts');

    expect($test->effects['returns'][0]['status'])->toBe('failed');
});

test('a committed import shows its counts', function () {
    [$test, $importId] = importStartImport();

    DataTableStatusStore::finish('import', $importId, ['processed' => 3, 'created' => 3, 'updated' => 0, 'errorCount' => 0, 'rolledBack' => false]);

    $test->call('refreshDataTableImportStatus')
        ->assertSee('3 created, 0 updated, 0 with errors.')
        ->assertDontSee('Nothing was imported');
});

test('a server set import property cannot be changed by the client', function (string $property, mixed $value) {
    $this->expectException(CannotUpdateLockedPropertyException::class);

    Livewire::test(PostsTable::class)->set($property, $value);
})->with('serverSetProperties');

dataset('serverSetProperties', fn () => [
    'header' => ['dataTableImportHeader', ['id', 'title']],
    'fields' => ['dataTableImportFields', [['name' => 'is_admin', 'label' => 'Admin', 'required' => false]]],
    'table being mapped' => ['dataTableImportTable', 'posts'],
    'table the file was sent to' => ['dataTableImportUploadTable', 'posts'],
]);

test('a file sent in one tables modal is not ready in anothers', function () {
    $test = Livewire::test(TwoExportableImportableTables::class)
        ->call('openDataTableImport', 'drafts')
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"));
    $component = $test->instance();

    expect($component->hasDataTableImportFile($component->drafts()))->toBeTrue();
    expect($component->hasDataTableImportFile($component->published()))->toBeFalse();

    $test->call('openDataTableImport', 'published')->assertSet('dataTableImportFile', null);
});

test('a field guessed for two columns is flagged right away', function () {
    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', File::createWithContent('posts.csv', "Title,title_\nOne,Two\n"))
        ->call('prepareDataTableImport', 'posts')
        ->assertSet('dataTableImportMapping', ['title', 'title'])
        ->assertHasErrors([
            'dataTableImportMapping.0' => 'This field is already matched to another file column.',
            'dataTableImportMapping.1' => 'This field is already matched to another file column.',
        ]);
});

test('a tampered mapping value that is not a field name is ignored', function () {
    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', File::createWithContent('posts.csv', "title\nOne\n"))
        ->call('prepareDataTableImport', 'posts')
        ->set('dataTableImportMapping', [['title']])
        ->assertHasNoErrors()
        ->call('runDataTableImport', 'posts')
        ->assertHasErrors(['dataTableImportMapping' => 'Match at least one file column to a field.']);
});

test('an import whose job never ran in the request is not swallowed', function () {
    Storage::fake('local');

    try {
        Livewire::test(ImportUnserializableMountStatePostsTable::class)
            ->set('dataTableImportFile', File::createWithContent('posts.csv', "title\nOne\n"))
            ->call('prepareDataTableImport', 'posts')
            ->call('runDataTableImport', 'posts');

        $this->fail('The import should have thrown.');
    } catch (Exception $exception) {
        $this->assertStringContainsString("Serialization of 'Closure' is not allowed", $exception->getMessage());
    }

    expect(Post::count())->toBe(0);
});

test('a differently cased table key is refused', function () {
    try {
        Livewire::test(PostsTable::class)->call('openDataTableImport', 'POSTS');
        $this->fail('A differently cased table key was accepted.');
    } catch (LogicException $exception) {
        expect($exception->getMessage())->toBe('Data table [POSTS] is not defined on the component.');
    }
});

test('a column without a name is said plainly', function () {
    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', File::createWithContent('posts.csv', "title,,slug,,x\nA,1,b,2,c\n"))
        ->call('prepareDataTableImport', 'posts')
        ->assertHasErrors(['dataTableImportFile' => 'Every column of the file needs a name in its first row.']);
});

test('refreshing a table without an import changes nothing', function () {
    [$test] = importStartImport();

    $before = $test->get('dataTableImportJobs');

    $test->call('refreshDataTableImportStatus', 'missing')
        ->assertSet('dataTableImportJobs', $before);
});

test('an import needs a file prepared for its table', function () {
    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('No file was prepared for data table [posts]: call prepareDataTableImport() first.');

    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "id,title\n1,Hello\n"))
        ->set('dataTableImportMapping', ['id' => 'title'])
        ->call('runDataTableImport', 'posts');
});

test('an import run in the request logs no queue warning', function () {
    Log::spy();
    config(['cache.default' => 'array', 'queue.default' => 'database', 'queue.connections.database' => ['driver' => 'database', 'retry_after' => 90]]);

    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
        ->call('prepareDataTableImport', 'posts')
        ->call('runDataTableImport', 'posts');

    Log::shouldNotHaveReceived('warning');
});

test('an error report that is gone is said in the modal', function () {
    Storage::fake('local');
    [$test, $importId] = importStartImport();

    DataTableStatusStore::finish('import', $importId, ['errorCount' => 1, 'errorReportPath' => 'datatable-imports/pruned.csv']);

    $test->call('refreshDataTableImportStatus')
        ->call('downloadDataTableImportErrors', 'posts')
        ->assertSet('dataTableImportJobs.posts.status.errorReportGone', true)
        ->assertSee('The error report is no longer available.');

    DataTableStatusStore::forget('import', $importId);

    $test->call('downloadDataTableImportErrors', 'posts')
        ->assertSet('dataTableImportJobs.posts.status.status', 'failed');
});

test('opening the import modal reads the imports status again', function () {
    [$test, $importId] = importStartImport();

    DataTableStatusStore::finish('import', $importId, ['processed' => 1]);

    $test->call('openDataTableImport', 'posts')
        ->assertSet('dataTableImportJobs.posts.status.status', 'finished');
});

test('the mapping is kept for its own table and let go for another', function () {
    $test = Livewire::test(TwoExportableImportableTables::class)
        ->call('openDataTableImport', 'drafts')
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
        ->call('prepareDataTableImport', 'drafts')
        ->call('openDataTableImport', 'drafts')
        ->assertSet('dataTableImportTable', 'drafts')
        ->assertSet('dataTableImportHeader', ['title']);

    $test->call('openDataTableImport', 'published')
        ->assertSet('dataTableImportTable', null)
        ->assertSet('dataTableImportHeader', [])
        ->assertSet('dataTableImportMapping', []);
});

test('a column named only with blanks is said plainly', function () {
    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', File::createWithContent('posts.csv', "title, ,slug\nA,1,b\n"))
        ->call('prepareDataTableImport', 'posts')
        ->assertHasErrors(['dataTableImportFile' => 'Every column of the file needs a name in its first row.']);
});

test('a header named after the field is matched to it in any locale', function () {
    Lang::addLines(['*.slug' => 'Apelido'], 'pt_BR');
    app()->setLocale('pt_BR');

    Livewire::test(ImportRequiredFieldsPostsTable::class)
        ->set('dataTableImportFile', File::createWithContent('posts.csv', "slug\nx\n"))
        ->call('prepareDataTableImport', 'posts')
        ->assertSet('dataTableImportMapping', ['slug']);
});

test('a header written as the untranslated label is matched in another locale', function () {
    Lang::addLines(['*.Summary' => 'Resumo'], 'pt_BR');
    app()->setLocale('pt_BR');

    Livewire::test(ImportRequiredFieldsPostsTable::class)
        ->set('dataTableImportFile', File::createWithContent('posts.csv', "Summary\nx\n"))
        ->call('prepareDataTableImport', 'posts')
        ->assertSet('dataTableImportMapping', ['slug']);
});

test('preparing an import needs the error report writer', function () {
    $test = Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"));

    OverrideFlags::$unavailableClasses = [Writer::class];

    try {
        $test->call('prepareDataTableImport', 'posts');
        $this->fail('The file was read without the error report writer.');
    } catch (LogicException $exception) {
        $this->assertStringContainsString('The [league/csv] package is required', $exception->getMessage());
    } finally {
        OverrideFlags::$unavailableClasses = [];
    }

    $test->assertSet('dataTableImportHeader', []);
});

test('running an import needs the error report writer', function () {
    Bus::fake();

    $test = Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
        ->call('prepareDataTableImport', 'posts');

    OverrideFlags::$unavailableClasses = [Writer::class];

    try {
        $test->call('runDataTableImport', 'posts');
        $this->fail('The import ran without the error report writer.');
    } catch (LogicException $exception) {
        $this->assertStringContainsString('The [league/csv] package is required', $exception->getMessage());
    } finally {
        OverrideFlags::$unavailableClasses = [];
    }

    Bus::assertNotDispatched(ImportDataTableJob::class);
});

test('a table cannot be made importable without any reader', function () {
    OverrideFlags::$unavailableClasses = [Reader::class];

    try {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Importing DataTable data requires the [league/csv] package');

        DataTableBuilder::make(key: 'posts')->for(Post::class)->importable();
    } finally {
        OverrideFlags::$unavailableClasses = [];
    }
});

test('a file replaced after preparing is checked again', function (?Closure $file) {
    Bus::fake();

    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
        ->call('prepareDataTableImport', 'posts')
        ->set('dataTableImportFile', $file instanceof Closure ? $file() : null)
        ->call('runDataTableImport', 'posts')
        ->assertHasErrors('dataTableImportFile')
        ->assertSet('dataTableImportJobs', []);

    Bus::assertNotDispatched(ImportDataTableJob::class);
})->with('filesReplacedAfterPreparing');

dataset('filesReplacedAfterPreparing', fn () => [
    'removed' => [null],
    'not a csv' => [fn () => File::createWithContent('photo.csv', 'not really')->mimeType('image/png')],
]);

test('an import sent to the queue warns about an unshared status store', function () {
    Bus::fake();
    Log::spy();
    config(['cache.default' => 'array', 'queue.default' => 'database', 'queue.connections.database' => ['driver' => 'database', 'retry_after' => 90]]);

    Livewire::test(ImportQueuedPostsTable::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
        ->call('prepareDataTableImport', 'posts')
        ->call('runDataTableImport', 'posts');

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'import status'));
});

test('starting an import lets go of the file and its mapping', function () {
    Bus::fake();

    Livewire::test(PostsTable::class)
        ->call('openDataTableImport', 'posts')
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
        ->call('prepareDataTableImport', 'posts')
        ->call('runDataTableImport', 'posts')
        ->assertSet('dataTableImportFile', null)
        ->assertSet('dataTableImportUploadTable', null)
        ->assertSet('dataTableImportTable', null)
        ->assertSet('dataTableImportHeader', [])
        ->assertSet('dataTableImportMapping', []);
});

test('resetting a tables import lets go of the file sent in its modal', function () {
    Livewire::test(TwoExportableImportableTables::class)
        ->call('openDataTableImport', 'drafts')
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
        ->call('resetDataTableImport', 'drafts')
        ->assertSet('dataTableImportFile', null)
        ->assertSet('dataTableImportUploadTable', null);
});

test('resetting a tables import lets go of its mapping', function () {
    Livewire::test(TwoExportableImportableTables::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
        ->call('prepareDataTableImport', 'drafts')
        ->call('resetDataTableImport', 'drafts')
        ->assertSet('dataTableImportTable', null)
        ->assertSet('dataTableImportHeader', []);
});

test('resetting another tables import keeps the mapping', function () {
    Livewire::test(TwoExportableImportableTables::class)
        ->call('openDataTableImport', 'drafts')
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
        ->call('prepareDataTableImport', 'drafts')
        ->call('resetDataTableImport', 'published')
        ->assertSet('dataTableImportTable', 'drafts')
        ->assertSet('dataTableImportHeader', ['title'])
        ->assertNotSet('dataTableImportFile', null);
});

test('a file left with no column to map stays at the upload step', function () {
    // Only the primary key, which the table leaves out.
    $test = Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "id\n1\n"))
        ->call('prepareDataTableImport', 'posts')
        ->assertSet('dataTableImportHeader', []);
    $component = $test->instance();

    expect($component->dataTableImportStep($component->posts()))->toBe('upload');
});

test('changing a select clears the error of the last run', function () {
    Bus::fake();

    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
        ->call('prepareDataTableImport', 'posts')
        ->set('dataTableImportMapping', [''])
        ->call('runDataTableImport', 'posts')
        ->assertHasErrors('dataTableImportMapping')
        ->set('dataTableImportMapping.0', 'title')
        ->assertHasNoErrors('dataTableImportMapping');
});

test('a file over the configured size is refused', function () {
    config(['datatable.import.max_file_size' => 1]);

    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\n".str_repeat("Hello\n", 400)))
        ->call('prepareDataTableImport', 'posts')
        ->assertHasErrors('dataTableImportFile')
        ->assertSet('dataTableImportHeader', []);
});

test('a file of another extension is refused under the file field', function () {
    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', File::createWithContent('posts.txt', "title\nHello\n")->mimeType('text/plain'))
        ->call('prepareDataTableImport', 'posts')
        ->assertHasErrors('dataTableImportFile');
});

test('a file with a mime type given to its format is accepted', function (string $name, string $mimeType) {
    $content = str_ends_with($name, '.xlsx') ? xlsx(['title']) : "title\nHello\n";

    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', File::createWithContent($name, $content)->mimeType($mimeType))
        ->call('prepareDataTableImport', 'posts')
        ->assertHasNoErrors()
        ->assertSet('dataTableImportHeader', ['title']);
})->with('acceptedMimeTypes');

dataset('acceptedMimeTypes', fn () => [
    'csv as application/csv' => ['posts.csv', 'application/csv'],
    'csv as Excel' => ['posts.csv', 'application/vnd.ms-excel'],
    'xlsx' => ['posts.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
    'xlsx as zip' => ['posts.xlsx', 'application/zip'],
]);

test('the format options are labelled in upper case', function () {
    expect(Livewire::test(PostsTable::class)->instance()->availableDataTableImportFormatOptions())->toBe(['csv' => 'CSV', 'xlsx' => 'XLSX']);
});

test('uploading a disallowed file type is rejected before it touches the disk', function () {
    // Under the file input's name, where the modal shows it.
    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', File::create('malicious.php', 10))
        ->call('prepareDataTableImport', 'posts')
        ->assertHasErrors('dataTableImportFile');
});

test('importing hands the job the mapping by header', function () {
    Bus::fake();

    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', File::createWithContent('posts.csv', "Name,Is Admin\nHello,1\n"))
        ->call('prepareDataTableImport', 'posts')
        ->set('dataTableImportMapping', ['Name' => 'title', 'Is Admin' => 'is_admin'])
        ->call('runDataTableImport', 'posts');

    Bus::assertDispatched(ImportDataTableJob::class, fn (ImportDataTableJob $job) => $job->columnMapping === ['Name' => 'title', 'Is Admin' => 'is_admin']);
});

test('preparing the import prefills the mapping from matching headers', function () {
    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', File::createWithContent('posts.csv', "Title,Slug,Unknown Column\nHello,hello,x\n"))
        ->call('prepareDataTableImport', 'posts')
        ->assertSet('dataTableImportMapping', ['title', 'slug', '']);
});

test('preparing the import matches headers ignoring accents and case', function () {
    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', File::createWithContent('posts.csv', "TITULO,Slug\nHello,hello\n"))
        ->call('prepareDataTableImport', 'posts')
        ->assertSet('dataTableImportMapping', ['title', 'slug']);
});

test('preparing the import matches headers translated from the raw field name', function () {
    Lang::addLines(['*.slug' => 'Identificador'], 'pt_BR');
    app()->setLocale('pt_BR');

    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', File::createWithContent('posts.csv', "Titulo,Identificador\nHello,hello\n"))
        ->call('prepareDataTableImport', 'posts')
        ->assertSet('dataTableImportMapping', ['title', 'slug']);
});

test('preparing the import hides the primary key column from the file', function () {
    $test = Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', File::createWithContent('posts.csv', "Id,Title\n1,Hello\n"))
        ->call('prepareDataTableImport', 'posts');

    $test->assertSet('dataTableImportHeader', ['Title']);
    $test->assertSet('dataTableImportMapping', ['title']);
});

test('importing dispatches the job with the livewire component name not the raw class', function () {
    Bus::fake();

    $test = Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', File::createWithContent('posts.csv', "Name\nHello\n"))
        ->call('prepareDataTableImport', 'posts')
        ->set('dataTableImportMapping', ['Name' => 'title'])
        ->call('runDataTableImport', 'posts');

    $expectedName = $test->instance()->getName();

    Bus::assertDispatched(ImportDataTableJob::class, fn (ImportDataTableJob $job) => $job->componentName === $expectedName
        && $job->componentName !== PostsTable::class);
});

test('importing through the live component actually completes the queued job', function () {
    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', File::createWithContent('posts.csv', "Name\nHello world\n"))
        ->call('prepareDataTableImport', 'posts')
        ->set('dataTableImportMapping', ['Name' => 'title'])
        ->call('runDataTableImport', 'posts');

    expect(Post::sole()->title)->toBe('Hello world');
});

/**
 * The import id is locked, so it can only come from the server: running an import sets it.
 *
 * @return array{0: Testable, 1: string}
 */
function importStartImport(): array
{
    Bus::fake();

    $test = Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
        ->call('prepareDataTableImport', 'posts')
        ->set('dataTableImportMapping', ['title' => 'title'])
        ->call('runDataTableImport', 'posts');

    return [$test, $test->get('dataTableImportJobs.posts.id')];
}

/**
 * The content of an XLSX file with $header and one row, written by OpenSpout to a temporary file it removes.
 *
 * @param  array<int, string>  $header
 */
function xlsx(array $header): string
{
    $path = tempnam(sys_get_temp_dir(), 'xlsx-test-');

    try {
        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues($header));
        $writer->addRow(Row::fromValues(array_fill(0, count($header), 'x')));
        $writer->close();

        return file_get_contents($path);
    } finally {
        unlink($path);
    }
}

class ImportPriorityPostsTable extends Component
{
    use InteractsWithDataTable;

    public string $titleLabel = 'Common Header';

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'))
            ->importable(fn ($config) => $config->field('title', fn ($field) => $field->label($this->titleLabel)));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class ImportNormalizationPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('is_admin'))
            ->importable();
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class ImportNoPrimaryKeyPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->column(TextColumn::make('id'))
            ->column(TextColumn::make('title'))
            ->importable();
    }

    public function render()
    {
        // Deliberately does not render <x-datatable>: this builder never calls
        // ->for(), so it has no query source and cannot paginate rows. It only
        // exists to exercise prepareDataTableImport()'s header filtering when
        // no primary key resolver is available.
        return '<div></div>';
    }
}

/**
 * Sends every file to the queue: a file of one row is already at its threshold.
 */
class ImportQueuedPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->importable(fn ($config) => $config->async(1));
    }

    public function render()
    {
        return '<div>{{ $this->posts() }}</div>';
    }
}

class ImportRequiredFieldsPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug')->label('Summary'))
            ->importable(fn ($config) => $config->field('slug', fn ($field) => $field->required()));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class ImportUpsertKeyPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'))
            ->importable(fn ($config) => $config->upsert(uniqueBy: ['slug']));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class ImportByPrimaryKeyPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->importable(fn ($config) => $config->upsert(uniqueBy: ['id']));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class ImportUnserializableMountStatePostsTable extends Component
{
    use InteractsWithDataTable;

    public ClosureHolder $holder;

    public function mount(): void
    {
        $this->holder = new ClosureHolder;
    }

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->importable(fn ($config) => $config->withMountState(['holder']));
    }

    public function render()
    {
        return '<div>{{ $this->posts() }}</div>';
    }
}

class ClosureHolder implements Wireable
{
    public Closure $callback;

    public function __construct()
    {
        $this->callback = fn () => null;
    }

    public function toLivewire(): array
    {
        return [];
    }

    public static function fromLivewire($value): static
    {
        return new static;
    }
}

test('the upload field states the size the import enforces', function (?int $maxFileSize, string $expected) {
    if ($maxFileSize !== null) {
        config(['datatable.import.max_file_size' => $maxFileSize]);
    }

    $html = withTallKitStubs(fn () => Livewire::test(PostsTable::class)->html());

    $this->assertMatchesRegularExpression('/<tk:upload [^>]*max-size="'.$expected.'"/', $html);
})->with([
    'the default, 10 MB' => [null, '10240'],
    '5 MB' => [5120, '5120'],
]);
