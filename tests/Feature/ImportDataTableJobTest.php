<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Events\DataTableImportFinished;
use Datalogix\DataTable\Exceptions\DataTableJobException;
use Datalogix\DataTable\Jobs\ImportDataTableJob;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableImportUnauthorized;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithoutImport;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Csv\Exception as CsvException;
use Livewire\Livewire;
use LogicException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Exception\IOException;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use ZipArchive;

class ImportDataTableJobTest extends TestCase
{
    public function test_handling_the_job_imports_rows_from_the_local_disk_and_marks_the_status_finished(): void
    {
        Storage::fake('local');
        Event::fake();

        $componentName = Livewire::test(PostsTable::class)->instance()->getName();
        $importId = (string) Str::uuid();
        $path = "datatable-imports/{$importId}.csv";

        Storage::disk('local')->put($path, "Title,Slug\nHello world,hello-world\nSecond post,second-post\n");
        DataTableStatusStore::start('import', $importId);

        $job = new ImportDataTableJob(
            componentName: $componentName,
            dataTableKey: 'posts',
            mountState: [],
            disk: 'local',
            path: $path,
            format: 'csv',
            columnMapping: ['Title' => 'title', 'Slug' => 'slug'],
            importId: $importId,
        );

        $job->handle();

        $this->assertSame(2, Post::count());
        $this->assertSame('Hello world', Post::where('slug', 'hello-world')->sole()->title);

        // The source file is deleted straight from the local disk in the
        // `finally` block, with no separate temp-file dance for a local disk.
        Storage::disk('local')->assertMissing($path);

        $status = DataTableStatusStore::get('import', $importId);

        $this->assertSame('finished', $status['status']);
        $this->assertSame(2, $status['processed']);
        $this->assertSame(2, $status['created']);
        $this->assertSame(0, $status['updated']);
        $this->assertSame(0, $status['errorCount']);
        $this->assertFalse($status['rolledBack']);
        $this->assertNull($status['errorReportPath']);
        $this->assertNull($status['errorReportDisk']);

        Event::assertDispatched(DataTableImportFinished::class, function (DataTableImportFinished $event) use ($importId) {
            return $event->importId === $importId
                && $event->dataTableKey === 'posts'
                && $event->result->processed === 2
                && $event->result->created === 2
                && $event->result->errorCount === 0
                && $event->errorReportPath === null;
        });
    }

    public function test_handling_the_job_throws_a_logic_exception_instead_of_fataling_when_the_data_table_is_not_importable(): void
    {
        Storage::fake('local');

        $componentName = Livewire::test(PostsTableWithoutImport::class)->instance()->getName();
        $importId = (string) Str::uuid();
        $path = "datatable-imports/{$importId}.csv";

        Storage::disk('local')->put($path, "Title\nHello\n");

        $job = new ImportDataTableJob(
            componentName: $componentName,
            dataTableKey: 'posts',
            mountState: [],
            disk: 'local',
            path: $path,
            format: 'csv',
            columnMapping: ['Title' => 'title'],
            importId: $importId,
        );

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Data table [posts] is not importable.');

        $job->handle();
    }

    public function test_handling_the_job_throws_a_job_exception_with_a_user_message_when_the_import_is_no_longer_authorized(): void
    {
        Storage::fake('local');

        $componentName = Livewire::test(PostsTableImportUnauthorized::class)->instance()->getName();
        $importId = (string) Str::uuid();
        $path = "datatable-imports/{$importId}.csv";

        Storage::disk('local')->put($path, "Title\nHello\n");

        $job = new ImportDataTableJob(
            componentName: $componentName,
            dataTableKey: 'posts',
            mountState: [],
            disk: 'local',
            path: $path,
            format: 'csv',
            columnMapping: ['Title' => 'title'],
            importId: $importId,
        );

        try {
            $job->handle();
            $this->fail('Expected a DataTableJobException.');
        } catch (DataTableJobException $exception) {
            $this->assertSame('Data table [posts] import is no longer authorized.', $exception->getMessage());
            $this->assertSame(['You are no longer allowed to import this table.', []], $exception->userMessage());
        }
    }

    public function test_failed_deletes_the_uploaded_source_file_and_marks_the_status_failed(): void
    {
        Storage::fake('local');

        $importId = (string) Str::uuid();
        $path = "datatable-imports/{$importId}.csv";

        Storage::disk('local')->put($path, "Title\nHello\n");
        DataTableStatusStore::start('import', $importId);

        $job = new ImportDataTableJob(
            componentName: 'irrelevant',
            dataTableKey: 'posts',
            mountState: [],
            disk: 'local',
            path: $path,
            format: 'csv',
            columnMapping: ['Title' => 'title'],
            importId: $importId,
        );

        $job->failed(new \Exception('boom'));

        Storage::disk('local')->assertMissing($path);
        $this->assertSame(['status' => 'failed'], DataTableStatusStore::get('import', $importId));
    }

    public function test_a_timeout_after_the_import_finished_leaves_it_finished(): void
    {
        Storage::fake('local');

        $importId = (string) Str::uuid();
        $path = "datatable-imports/{$importId}.csv";

        // The second row has no title, which is required: the import writes an error report.
        Storage::disk('local')->put($path, "Title,Slug\nHello,hello\n,blank-title\n");
        DataTableStatusStore::start('import', $importId);

        $job = new ImportDataTableJob(
            componentName: Livewire::test(PostsTable::class)->instance()->getName(),
            dataTableKey: 'posts',
            mountState: [],
            disk: 'local',
            path: $path,
            format: 'csv',
            columnMapping: ['Title' => 'title'],
            importId: $importId,
        );

        $job->handle();

        // The worker's timeout goes off while a slow listener of the finished event still runs.
        $job->failed(new TimeoutExceededException('Timed out.'));

        $status = DataTableStatusStore::get('import', $importId);

        $this->assertSame('finished', $status['status']);
        $this->assertSame(1, Post::count());
        $this->assertSame("datatable-imports/{$importId}-errors.csv", $status['errorReportPath']);
        Storage::disk('local')->assertExists($status['errorReportPath']);
    }

    public function test_failed_keeps_the_user_message_of_a_job_exception_for_the_modal(): void
    {
        $importId = (string) Str::uuid();

        $job = new ImportDataTableJob(
            componentName: 'irrelevant',
            dataTableKey: 'posts',
            mountState: [],
            disk: 'local',
            path: 'datatable-imports/missing.csv',
            format: 'csv',
            columnMapping: ['Title' => 'title'],
            importId: $importId,
        );

        $job->failed(new DataTableJobException('log text', 'The file could not be read as a valid :format file.', ['format' => 'CSV']));

        $this->assertSame(
            ['status' => 'failed', 'message' => ['The file could not be read as a valid :format file.', ['format' => 'CSV']]],
            DataTableStatusStore::get('import', $importId),
        );
    }

    public function test_handling_the_job_materializes_a_remote_source_file_imports_it_and_persists_the_error_report_remotely(): void
    {
        Storage::fake('remote');
        config(['filesystems.disks.remote.driver' => 's3']);

        $componentName = Livewire::test(PostsTable::class)->instance()->getName();
        $importId = (string) Str::uuid();
        $path = "datatable-imports/{$importId}.csv";

        // Second row has a blank Title, which is required, so it will fail
        // validation and be recorded as a row error.
        Storage::disk('remote')->put($path, "Title,Slug\nHello world,hello-world\n,blank-title\n");

        $job = new ImportDataTableJob(
            componentName: $componentName,
            dataTableKey: 'posts',
            mountState: [],
            disk: 'remote',
            path: $path,
            format: 'csv',
            columnMapping: ['Title' => 'title', 'Slug' => 'slug'],
            importId: $importId,
        );

        $job->handle();

        $this->assertSame(1, Post::count());

        Storage::disk('remote')->assertMissing($path);

        $errorReportPath = "datatable-imports/{$importId}-errors.csv";
        Storage::disk('remote')->assertExists($errorReportPath);
        $this->assertStringContainsString('blank-title', Storage::disk('remote')->get($errorReportPath));

        $status = DataTableStatusStore::get('import', $importId);

        $this->assertSame('finished', $status['status']);
        $this->assertSame(2, $status['processed']);
        $this->assertSame(1, $status['created']);
        $this->assertSame(1, $status['errorCount']);
        $this->assertSame($errorReportPath, $status['errorReportPath']);
        $this->assertSame('remote', $status['errorReportDisk']);
    }

    public function test_handling_the_job_converts_a_low_level_csv_parser_exception_into_a_job_exception_the_user_can_be_shown(): void
    {
        Storage::fake('local');

        $componentName = Livewire::test(PostsTable::class)->instance()->getName();
        $importId = (string) Str::uuid();
        $path = "datatable-imports/{$importId}.csv";

        // An entirely empty "CSV" file makes league/csv throw a SyntaxError
        // while reading the header row, which the job must translate into a
        // DataTableJobException rather than letting the low-level exception bubble.
        Storage::disk('local')->put($path, '');

        $job = new ImportDataTableJob(
            componentName: $componentName,
            dataTableKey: 'posts',
            mountState: [],
            disk: 'local',
            path: $path,
            format: 'csv',
            columnMapping: ['Title' => 'title'],
            importId: $importId,
        );

        try {
            $job->handle();
            $this->fail('Expected a DataTableJobException.');
        } catch (DataTableJobException $exception) {
            $this->assertSame('The uploaded file could not be read as a valid [csv] file.', $exception->getMessage());
            $this->assertSame(['The file could not be read as a valid :format file.', ['format' => 'CSV']], $exception->userMessage());
            $this->assertInstanceOf(CsvException::class, $exception->getPrevious());
        }

        // What handle() throws is what failed() keeps for the modal.
        $job->failed($exception);

        $this->assertSame(
            ['status' => 'failed', 'message' => ['The file could not be read as a valid :format file.', ['format' => 'CSV']]],
            DataTableStatusStore::get('import', $importId),
        );
    }

    public function test_a_row_the_reader_cannot_read_fails_the_job_with_the_unreadable_file_message(): void
    {
        Storage::fake('local');

        $componentName = Livewire::test(PostsTable::class)->instance()->getName();
        $importId = (string) Str::uuid();
        $path = "datatable-imports/{$importId}.xlsx";

        // The header reads fine; the cell of row 2 is past libxml's limit for one text node (10,000,000 bytes), so
        // it only fails once the rows are read.
        $source = tempnam(sys_get_temp_dir(), 'xlsx-import-').'.xlsx';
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

        $job = new ImportDataTableJob(
            componentName: $componentName,
            dataTableKey: 'posts',
            mountState: [],
            disk: 'local',
            path: $path,
            format: 'xlsx',
            columnMapping: ['Title' => 'title'],
            importId: $importId,
        );

        try {
            $job->handle();
            $this->fail('Expected a DataTableJobException.');
        } catch (DataTableJobException $exception) {
            $this->assertSame('The uploaded file could not be read as a valid [xlsx] file.', $exception->getMessage());
            $this->assertSame(['The file could not be read as a valid :format file.', ['format' => 'XLSX']], $exception->userMessage());
            $this->assertInstanceOf(IOException::class, $exception->getPrevious());
        }

        $this->assertSame(0, Post::count());
    }

    public function test_the_import_job_reports_errors_in_the_locale_it_was_started_in(): void
    {
        Storage::fake('local');
        Lang::addLines(['validation.required' => 'O campo :attribute é obrigatório.'], 'pt_BR');
        app()->setLocale('en');

        $importId = (string) Str::uuid();
        $path = "datatable-imports/{$importId}.csv";

        Storage::disk('local')->put($path, "Title,Slug\n,blank-title\n");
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
            locale: 'pt_BR',
        ))->handle();

        $errorReportPath = DataTableStatusStore::get('import', $importId)['errorReportPath'];

        $this->assertStringContainsString('obrigatório', Storage::disk('local')->get($errorReportPath));
        $this->assertSame('en', app()->getLocale());
    }

    public function test_starting_an_import_passes_the_locale_to_the_job(): void
    {
        Storage::fake('local');
        Bus::fake();
        app()->setLocale('pt_BR');

        Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "Title\nHello\n"))
            ->call('prepareDataTableImport', 'posts')
            ->set('dataTableImportMapping', ['Title' => 'title'])
            ->call('runDataTableImport', 'posts');

        Bus::assertDispatched(ImportDataTableJob::class, fn (ImportDataTableJob $job) => $job->locale === 'pt_BR');
    }

    public function test_the_queue_connection_name_and_timeout_come_from_the_config(): void
    {
        config(['datatable.import.queue' => ['connection' => 'redis', 'name' => 'imports', 'timeout' => 300]]);

        $job = new ImportDataTableJob('component', 'posts', [], 'local', 'file.csv', 'csv', [], 'id');

        $this->assertSame('redis', $job->connection);
        $this->assertSame('imports', $job->queue);
        $this->assertSame(300, $job->timeout);
    }

    public function test_the_job_uses_the_default_queue_when_nothing_is_configured(): void
    {
        $job = new ImportDataTableJob('component', 'posts', [], 'local', 'file.csv', 'csv', [], 'id');

        $this->assertNull($job->connection);
        $this->assertNull($job->queue);
        $this->assertSame(900, $job->timeout);
    }
}
