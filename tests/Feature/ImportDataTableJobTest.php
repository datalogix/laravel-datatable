<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Events\DataTableImportFinished;
use Datalogix\DataTable\Exceptions\DataTableJobException;
use Datalogix\DataTable\Import\DataTableImporter;
use Datalogix\DataTable\Jobs\ImportDataTableJob;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Support\LocalPath;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableImportUnauthorized;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithoutImport;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Csv\Exception as CsvException;
use Livewire\Component;
use Livewire\Livewire;
use LogicException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Exception\IOException;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use ReflectionProperty;
use RuntimeException;
use ZipArchive;

uses(TestCase::class);

test('handling the job imports rows from the local disk and marks the status finished', function () {
    Storage::fake('local');
    Event::fake();

    $importId = importDataTableJobStartImport("Title,Slug\nHello world,hello-world\nSecond post,second-post\n");
    $path = "datatable-imports/{$importId}.csv";

    job(PostsTable::class, $importId, ['Title' => 'title', 'Slug' => 'slug'])->handle();

    expect(Post::count())->toBe(2);
    expect(Post::where('slug', 'hello-world')->sole()->title)->toBe('Hello world');

    // The source file is deleted straight from the local disk in the
    // `finally` block, with no separate temp-file dance for a local disk.
    Storage::disk('local')->assertMissing($path);

    $status = DataTableStatusStore::get('import', $importId);

    expect($status['status'])->toBe('finished');
    expect($status['processed'])->toBe(2);
    expect($status['created'])->toBe(2);
    expect($status['updated'])->toBe(0);
    expect($status['errorCount'])->toBe(0);
    expect($status['rolledBack'])->toBeFalse();
    expect($status['errorReportPath'])->toBeNull();
    expect($status['errorReportDisk'])->toBeNull();

    Event::assertDispatched(DataTableImportFinished::class, fn (DataTableImportFinished $event) => $event->importId === $importId
        && $event->dataTableKey === 'posts'
        && $event->result->processed === 2
        && $event->result->created === 2
        && $event->result->errorCount === 0
        && $event->errorReportPath === null
        && $event->errorReportDisk === null);
});

test('handling the job throws a logic exception instead of fataling when the data table is not importable', function () {
    Storage::fake('local');

    $job = job(PostsTableWithoutImport::class, importDataTableJobStartImport("Title\nHello\n"), ['Title' => 'title']);

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('Data table [posts] is not importable.');

    $job->handle();
});

test('handling the job throws a job exception with a user message when the import is no longer authorized', function () {
    Storage::fake('local');

    $job = job(PostsTableImportUnauthorized::class, importDataTableJobStartImport("Title\nHello\n"), ['Title' => 'title']);

    try {
        $job->handle();
        $this->fail('Expected a DataTableJobException.');
    } catch (DataTableJobException $exception) {
        expect($exception->getMessage())->toBe('Data table [posts] import is no longer authorized.');
        expect($exception->userMessage())->toBe(['You are no longer allowed to import this table.', []]);
    }
});

test('failed deletes the uploaded source file and marks the status failed', function () {
    Storage::fake('local');

    $importId = importDataTableJobStartImport("Title\nHello\n");
    $path = "datatable-imports/{$importId}.csv";

    job('irrelevant', $importId, ['Title' => 'title'])->failed(new \Exception('boom'));

    Storage::disk('local')->assertMissing($path);
    expect(DataTableStatusStore::get('import', $importId))->toBe(['status' => 'failed']);
});

test('a timeout after the import finished leaves it finished', function () {
    Storage::fake('local');

    // The second row has no title, which is required: the import writes an error report.
    $importId = importDataTableJobStartImport("Title,Slug\nHello,hello\n,blank-title\n");
    $job = job(PostsTable::class, $importId, ['Title' => 'title']);

    $job->handle();

    // The worker's timeout goes off while a slow listener of the finished event still runs.
    $job->failed(new TimeoutExceededException('Timed out.'));

    $status = DataTableStatusStore::get('import', $importId);

    expect($status['status'])->toBe('finished');
    expect(Post::count())->toBe(1);
    expect($status['errorReportPath'])->toBe("datatable-imports/{$importId}-errors.csv");
    Storage::disk('local')->assertExists($status['errorReportPath']);
    $this->assertStringContainsString('The Título field is required.', Storage::disk('local')->get($status['errorReportPath']));
});

test('failed keeps the user message of a job exception for the modal', function () {
    $importId = (string) Str::uuid();

    job('irrelevant', $importId, ['Title' => 'title'])->failed(new DataTableJobException('log text', 'The file could not be read as a valid :format file.', ['format' => 'CSV']));

    expect(DataTableStatusStore::get('import', $importId))->toBe(['status' => 'failed', 'message' => ['The file could not be read as a valid :format file.', ['format' => 'CSV']]]);
});

test('handling the job materializes a remote source file imports it and persists the error report remotely', function () {
    Storage::fake('remote');
    config(['filesystems.disks.remote.driver' => 's3']);

    // Second row has a blank Title, which is required, so it will fail
    // validation and be recorded as a row error.
    $importId = importDataTableJobStartImport("Title,Slug\nHello world,hello-world\n,blank-title\n", 'remote');
    $path = "datatable-imports/{$importId}.csv";

    job(PostsTable::class, $importId, ['Title' => 'title', 'Slug' => 'slug'], 'remote')->handle();

    expect(Post::count())->toBe(1);

    Storage::disk('remote')->assertMissing($path);

    $errorReportPath = "datatable-imports/{$importId}-errors.csv";
    Storage::disk('remote')->assertExists($errorReportPath);
    $this->assertStringContainsString('blank-title', Storage::disk('remote')->get($errorReportPath));
    $this->assertStringContainsString('The Título field is required.', Storage::disk('remote')->get($errorReportPath));

    $status = DataTableStatusStore::get('import', $importId);

    expect($status['status'])->toBe('finished');
    expect($status['processed'])->toBe(2);
    expect($status['created'])->toBe(1);
    expect($status['errorCount'])->toBe(1);
    expect($status['errorReportPath'])->toBe($errorReportPath);
    expect($status['errorReportDisk'])->toBe('remote');
});

test('handling the job converts a low level csv parser exception into a job exception the user can be shown', function () {
    Storage::fake('local');

    // An entirely empty "CSV" file makes league/csv throw a SyntaxError
    // while reading the header row, which the job must translate into a
    // DataTableJobException rather than letting the low-level exception bubble.
    $importId = importDataTableJobStartImport('');
    $job = job(PostsTable::class, $importId, ['Title' => 'title']);

    try {
        $job->handle();
        $this->fail('Expected a DataTableJobException.');
    } catch (DataTableJobException $exception) {
        expect($exception->getMessage())->toBe('The uploaded file could not be read as a valid [csv] file.');
        expect($exception->userMessage())->toBe(['The file could not be read as a valid :format file.', ['format' => 'CSV']]);
        expect($exception->getPrevious())->toBeInstanceOf(CsvException::class);
    }

    // What handle() throws is what failed() keeps for the modal.
    $job->failed($exception);

    expect(DataTableStatusStore::get('import', $importId))->toBe(['status' => 'failed', 'message' => ['The file could not be read as a valid :format file.', ['format' => 'CSV']]]);
});

test('a row the reader cannot read fails the job with the unreadable file message', function () {
    Storage::fake('local');

    $importId = (string) Str::uuid();
    $path = "datatable-imports/{$importId}.xlsx";

    // The header reads fine; the cell of row 2 is past libxml's limit for one text node (10,000,000 bytes), so
    // it only fails once the rows are read.
    // A path ending in .xlsx (openspout picks the format by it): the empty file tempnam() made goes too.
    $base = tempnam(sys_get_temp_dir(), 'xlsx-import-');
    $source = $base.'.xlsx';
    $writer = new XlsxWriter;
    $writer->openToFile($source);
    $writer->addRow(Row::fromValues(['placeholder']));
    $writer->close();

    $zip = new ZipArchive;
    $zip->open($source);
    $zip->addFromString(
        'xl/worksheets/sheet1.xml',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
        .'<row r="1"><c r="A1" t="inlineStr"><is><t>Title</t></is></c></row>'
        .'<row r="2"><c r="A2" t="inlineStr"><is><t>'.str_repeat('a', 10_000_001).'</t></is></c></row>'
        .'</sheetData></worksheet>',
    );
    $zip->close();

    Storage::disk('local')->put($path, file_get_contents($source));
    unlink($source);
    unlink($base);

    $job = job(PostsTable::class, $importId, ['Title' => 'title'], format: 'xlsx');

    try {
        $job->handle();
        $this->fail('Expected a DataTableJobException.');
    } catch (DataTableJobException $exception) {
        expect($exception->getMessage())->toBe('The uploaded file could not be read as a valid [xlsx] file.');
        expect($exception->userMessage())->toBe(['The file could not be read as a valid :format file.', ['format' => 'XLSX']]);
        expect($exception->getPrevious())->toBeInstanceOf(IOException::class);
    }

    expect(Post::count())->toBe(0);
});

test('the import job reports errors in the locale it was started in', function () {
    Storage::fake('local');
    Lang::addLines(['validation.required' => 'O campo :attribute é obrigatório.'], 'pt_BR');
    app()->setLocale('en');

    $importId = importDataTableJobStartImport("Title,Slug\n,blank-title\n");

    job(PostsTable::class, $importId, ['Title' => 'title'], locale: 'pt_BR')->handle();

    $errorReportPath = DataTableStatusStore::get('import', $importId)['errorReportPath'];

    $this->assertStringContainsString('obrigatório', Storage::disk('local')->get($errorReportPath));
    expect(app()->getLocale())->toBe('en');
});

test('starting an import passes the locale to the job', function () {
    Storage::fake('local');
    Bus::fake();
    app()->setLocale('pt_BR');

    Livewire::test(PostsTable::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "Title\nHello\n"))
        ->call('prepareDataTableImport', 'posts')
        ->set('dataTableImportMapping', ['Title' => 'title'])
        ->call('runDataTableImport', 'posts');

    Bus::assertDispatched(ImportDataTableJob::class, fn (ImportDataTableJob $job) => $job->locale === 'pt_BR');
});

test('the queue connection name and timeout come from the config', function () {
    config(['datatable.import.queue' => ['connection' => 'redis', 'name' => 'imports', 'timeout' => 300]]);

    $job = new ImportDataTableJob('component', 'posts', [], 'local', 'file.csv', 'csv', [], 'id');

    expect($job->connection)->toBe('redis');
    expect($job->queue)->toBe('imports');
    expect($job->timeout)->toBe(300);
});

test('the job uses the default queue when nothing is configured', function () {
    $job = new ImportDataTableJob('component', 'posts', [], 'local', 'file.csv', 'csv', [], 'id');

    expect($job->connection)->toBeNull();
    expect($job->queue)->toBeNull();
    expect($job->timeout)->toBe(900);
});

test('the job never writes a column mapped to a field the table does not import', function () {
    Storage::fake('local');

    // Slug is fillable on the model, but not a field of this table.
    $importId = importDataTableJobStartImport("Title,Slug\nNew,hijacked\n");

    job(PostsImportedForAdmins::class, $importId, ['Title' => 'title', 'Slug' => 'slug'])->handle();

    expect(Post::sole()->slug)->toBeNull();
});

test('the job replays the mount state the table query depends on', function () {
    Storage::fake('local');
    Post::forceCreate(['title' => 'Shared', 'is_admin' => false]);

    $importId = importDataTableJobStartImport("Title\nShared\n");

    job(PostsImportedForAdmins::class, $importId, ['Title' => 'title'], mountState: ['adminsOnly' => true])->handle();

    // Only admin posts are listed: the post with the same title is not the table's to overwrite.
    $status = DataTableStatusStore::get('import', $importId);
    expect([$status['updated'], $status['errorCount']])->toBe([0, 1]);
    expect(Post::sole()->title)->toBe('Shared');
});

test('a remote import without errors leaves no error report', function () {
    Storage::fake('remote');
    config(['filesystems.disks.remote.driver' => 's3']);

    $importId = importDataTableJobStartImport("Title,Slug\nHello,hello\n", 'remote');

    job(PostsTable::class, $importId, ['Title' => 'title'], 'remote')->handle();

    expect(Post::count())->toBe(1);
    Storage::disk('remote')->assertMissing("datatable-imports/{$importId}-errors.csv");
});

test('a remote import removes its local working copies', function () {
    Storage::fake('remote');
    config(['filesystems.disks.remote.driver' => 's3']);

    $importId = importDataTableJobStartImport("Title,Slug\nHello,hello\n,blank\n", 'remote');

    // Only the copies this import made, as they stand while it reads its rows: the temporary directory is
    // shared, other processes come and go in it.
    $temporaryFiles = new ReflectionProperty(LocalPath::class, 'temporaryFiles');
    $before = array_keys($temporaryFiles->getValue());
    $copies = [];

    $this->app->resolving(DataTableImporter::class, function () use ($temporaryFiles, $before, &$copies) {
        $copies = array_values(array_filter(array_diff(array_keys($temporaryFiles->getValue()), $before), file_exists(...)));
    });

    job(PostsTable::class, $importId, ['Title' => 'title'], 'remote')->handle();

    // The source file and the error report.
    expect($copies)->toHaveCount(2);
    expect(array_filter($copies, file_exists(...)))->toBe([]);
});

test('an atomic import with an error is finished as rolled back', function () {
    Storage::fake('local');

    $importId = importDataTableJobStartImport("Title,Slug\nGood,good\n,blank\n");

    job(PostsImportedAtomically::class, $importId, ['Title' => 'title'])->handle();

    $status = DataTableStatusStore::get('import', $importId);
    expect($status['status'])->toBe('finished');
    expect($status['rolledBack'])->toBeTrue();
    expect([$status['created'], $status['errorCount']])->toBe([0, 1]);
    expect(Post::count())->toBe(0);
});

test('failed reports the exception', function () {
    Storage::fake('local');
    Exceptions::fake();

    $importId = importDataTableJobStartImport("Title\nHello\n");

    job(PostsTable::class, $importId, ['Title' => 'title'])->failed(new RuntimeException('boom'));

    Exceptions::assertReported(fn (RuntimeException $exception) => $exception->getMessage() === 'boom');
});

/**
 * Puts $csv where an upload of a new import goes, and starts its status.
 */
function importDataTableJobStartImport(string $csv, string $disk = 'local'): string
{
    $importId = (string) Str::uuid();

    Storage::disk($disk)->put("datatable-imports/{$importId}.csv", $csv);
    DataTableStatusStore::start('import', $importId);

    return $importId;
}

/**
 * The job of import $importId into the posts table of $component: a component class, or any name for a
 * job that never resolves it.
 */
function job(string $component, string $importId, array $mapping, string $disk = 'local', array $mountState = [], string $format = 'csv', ?string $locale = null): ImportDataTableJob
{
    return new ImportDataTableJob(
        componentName: class_exists($component) ? Livewire::test($component)->instance()->getName() : $component,
        dataTableKey: 'posts',
        mountState: $mountState,
        disk: $disk,
        path: "datatable-imports/{$importId}.{$format}",
        format: $format,
        columnMapping: $mapping,
        importId: $importId,
        locale: $locale,
    );
}

/**
 * Upserts by title, and lists only admin posts when the page was mounted with $adminsOnly.
 */
class PostsImportedForAdmins extends Component
{
    use InteractsWithDataTable;

    public bool $adminsOnly = false;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::query()->when($this->adminsOnly, fn ($query) => $query->where('is_admin', true)))
            ->column(TextColumn::make('title'))
            ->importable(fn ($config) => $config->upsert(['title']));
    }

    public function render()
    {
        return '<div></div>';
    }
}

class PostsImportedAtomically extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->importable(fn ($config) => $config->field('title', fn ($field) => $field->required())->atomic());
    }

    public function render()
    {
        return '<div></div>';
    }
}
