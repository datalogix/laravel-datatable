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
use Datalogix\DataTable\Tests\Fixtures\TwoExportableTables;
use Datalogix\DataTable\Tests\TestCase;
use Exception;
use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Livewire\Wireable;
use LogicException;

class InteractsWithDataTableImportTest extends TestCase
{
    public function test_when_a_header_could_match_multiple_fields_the_field_processed_first_wins(): void
    {
        Lang::addLines(['*.slug' => 'Common Header'], 'en');
        app()->setLocale('en');

        Livewire::test(ImportPriorityPostsTable::class)
            ->set('dataTableImportFile', File::createWithContent('posts.csv', "Common Header\nvalue\n"))
            ->call('prepareDataTableImport', 'posts')
            ->assertSet('dataTableImportMapping', ['title']);
    }

    public function test_normalizing_text_ignores_separators_and_extra_whitespace(): void
    {
        Livewire::test(ImportNormalizationPostsTable::class)
            ->set('dataTableImportFile', File::createWithContent(
                'posts.csv',
                "Is_Admin,is-admin,is.admin,  IS   ADMIN  \n1,1,1,1\n"
            ))
            ->call('prepareDataTableImport', 'posts')
            ->assertSet('dataTableImportMapping', ['is_admin', 'is_admin', 'is_admin', 'is_admin']);
    }

    public function test_the_import_header_is_unfiltered_when_the_table_has_no_primary_key_resolver(): void
    {
        Livewire::test(ImportNoPrimaryKeyPostsTable::class)
            ->set('dataTableImportFile', File::createWithContent('posts.csv', "Id,Title\n1,Hello\n"))
            ->call('prepareDataTableImport', 'posts')
            ->assertSet('dataTableImportHeader', ['Id', 'Title']);
    }

    public function test_a_csv_file_read_as_plain_text_is_accepted(): void
    {
        // What finfo calls a CSV separated by ";" with a BOM: the file this package exports for pt_BR.
        $file = File::createWithContent('export.csv', "\xEF\xBB\xBFtitle;slug\nHello;hello\n")->mimeType('text/plain');

        Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', $file)
            ->call('prepareDataTableImport', 'posts')
            ->assertHasNoErrors()
            ->assertSet('dataTableImportHeader', ['title', 'slug']);
    }

    public function test_a_file_named_like_a_csv_but_holding_something_else_is_refused(): void
    {
        $file = File::createWithContent('photo.csv', 'not really')->mimeType('image/png');

        Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', $file)
            ->call('prepareDataTableImport', 'posts')
            ->assertHasErrors('dataTableImportFile');
    }

    public function test_the_translated_header_an_export_writes_is_matched_back_to_its_field(): void
    {
        Lang::addLines(['*.Título' => 'Título do post'], 'pt_BR');
        app()->setLocale('pt_BR');

        Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', File::createWithContent('posts.csv', "Título do post\nHello\n"))
            ->call('prepareDataTableImport', 'posts')
            ->assertSet('dataTableImportMapping', ['title']);
    }

    public function test_an_empty_csv_file_is_reported_under_the_file_field(): void
    {
        Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', File::createWithContent('broken.csv', ''))
            ->call('prepareDataTableImport', 'posts')
            ->assertHasErrors(['dataTableImportFile' => 'The file could not be read as a valid CSV file.'])
            ->assertSet('dataTableImportHeader', []);
    }

    public function test_a_file_with_only_blank_headers_is_reported_under_the_file_field(): void
    {
        Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', File::createWithContent('blank.csv', ",,\n"))
            ->call('prepareDataTableImport', 'posts')
            ->assertHasErrors(['dataTableImportFile' => 'The file could not be read as a valid CSV file.']);
    }

    public function test_downloading_import_errors_without_a_report_throws_a_logic_exception(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('No import error report is available for this data table.');

        Livewire::test(PostsTable::class)
            ->call('downloadDataTableImportErrors', 'posts');
    }

    public function test_downloading_import_errors_sends_the_browser_to_the_report_when_one_is_available(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('datatable-imports/errors.csv', "row,errors\n1,failed\n");

        [$test, $importId] = $this->startImport();

        DataTableStatusStore::finish('import', $importId, [
            'processed' => 2,
            'errorCount' => 1,
            'errorReportPath' => 'datatable-imports/errors.csv',
            'errorReportDisk' => 'local',
        ]);

        $test->call('refreshDataTableImportStatus')->call('downloadDataTableImportErrors', 'posts');

        // The page is sent to a signed URL that streams the report.
        $response = $this->get($test->effects['redirect'])->assertDownload('import-errors.csv');

        $this->assertSame("row,errors\n1,failed\n", $response->streamedContent());
    }

    public function test_the_import_error_report_is_handed_out_once_and_then_deleted(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('datatable-imports/errors.csv', "row,errors\n1,failed\n");

        [$test, $importId] = $this->startImport();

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
        $this->assertSame($expected, DataTableStatusStore::get('import', $importId));

        // Asked again (a double click), the modal shows the result again instead of an error.
        $test->call('downloadDataTableImportErrors', 'posts')
            ->assertNoRedirect()
            ->assertSet('dataTableImportJobs.posts.status', $expected);
    }

    public function test_preparing_the_import_is_forbidden_server_side_when_not_authorized(): void
    {
        Livewire::test(ImportUnauthorizedPostsTable::class)
            ->call('prepareDataTableImport', 'posts')
            ->assertForbidden();
    }

    public function test_running_the_import_is_forbidden_server_side_when_not_authorized(): void
    {
        Livewire::test(ImportUnauthorizedPostsTable::class)
            ->call('runDataTableImport', 'posts')
            ->assertForbidden();
    }

    public function test_preparing_the_import_for_a_table_that_was_never_made_importable_throws_a_logic_exception(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Data table [posts] is not importable.');

        Livewire::test(NonImportablePostsTable::class)
            ->call('prepareDataTableImport', 'posts');
    }

    public function test_resetting_the_import_clears_every_transient_property(): void
    {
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

        [$test] = $this->startImport();

        $test->call('refreshDataTableImportStatus')
            ->assertSet('dataTableImportJobs.posts.status', ['status' => 'processing'])
            ->call('resetDataTableImport')
            ->assertSet('dataTableImportFile', null)
            ->assertSet('dataTableImportHeader', [])
            ->assertSet('dataTableImportFields', [])
            ->assertSet('dataTableImportMapping', [])
            ->assertSet('dataTableImportJobs', []);
    }

    public function test_a_header_with_a_dot_is_mapped_by_its_position_and_reaches_the_import_by_its_name(): void
    {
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
    }

    public function test_a_new_file_is_refused_while_the_tables_import_is_still_running(): void
    {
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
    }

    public function test_the_mapping_selects_are_bound_by_position(): void
    {
        $html = Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', File::createWithContent('posts.csv', "Título,Obs.\nOlá,x\n"))
            ->call('prepareDataTableImport', 'posts')
            ->html();

        $this->assertStringContainsString('wire:model.live="dataTableImportMapping.1"', $html);
        $this->assertStringNotContainsString('dataTableImportMapping.Obs.', $html);
    }

    public function test_the_client_cannot_point_the_import_id_at_another_import(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(PostsTable::class)->set('dataTableImportJobs.posts.id', 'someone-elses-import');
    }

    public function test_the_client_cannot_overwrite_the_import_status(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(PostsTable::class)->set('dataTableImportJobs', ['posts' => ['id' => 'x', 'status' => ['status' => 'finished']]]);
    }

    public function test_running_an_import_with_no_column_matched_is_refused_before_anything_is_queued(): void
    {
        Bus::fake();

        Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
            ->call('prepareDataTableImport', 'posts')
            ->set('dataTableImportMapping', [''])
            ->call('runDataTableImport', 'posts')
            ->assertHasErrors(['dataTableImportMapping'])
            ->assertSet('dataTableImportJobs', []);

        Bus::assertNotDispatched(ImportDataTableJob::class);
    }

    public function test_running_an_import_with_a_required_field_unmatched_is_refused(): void
    {
        Bus::fake();

        $test = Livewire::test(ImportRequiredFieldsPostsTable::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title,other\nHello,x\n"))
            ->call('prepareDataTableImport', 'posts')
            ->set('dataTableImportMapping', ['title', ''])
            ->call('runDataTableImport', 'posts')
            ->assertHasErrors(['dataTableImportMapping'])
            ->assertSet('dataTableImportJobs', []);

        $this->assertSame('Match a file column to each required field: Summary.', $test->errors()->first('dataTableImportMapping'));

        Bus::assertNotDispatched(ImportDataTableJob::class);
    }

    public function test_running_an_import_with_an_upsert_key_unmatched_is_refused(): void
    {
        Bus::fake();

        $test = Livewire::test(ImportUpsertKeyPostsTable::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title,other\nHello,x\n"))
            ->call('prepareDataTableImport', 'posts')
            ->set('dataTableImportMapping', ['title', ''])
            ->call('runDataTableImport', 'posts')
            ->assertHasErrors(['dataTableImportMapping'])
            ->assertSet('dataTableImportJobs', []);

        $this->assertSame('Match a file column to each required field: Slug.', $test->errors()->first('dataTableImportMapping'));

        Bus::assertNotDispatched(ImportDataTableJob::class);
    }

    public function test_an_unmatched_primary_key_does_not_hold_up_an_upsert_by_it(): void
    {
        Bus::fake();

        Livewire::test(ImportByPrimaryKeyPostsTable::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
            ->call('prepareDataTableImport', 'posts')
            ->set('dataTableImportMapping', ['title'])
            ->call('runDataTableImport', 'posts')
            ->assertHasNoErrors();

        Bus::assertDispatched(ImportDataTableJob::class);
    }

    public function test_the_fields_a_file_must_match_are_marked_as_required(): void
    {
        Livewire::test(ImportRequiredFieldsPostsTable::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title,other\nHello,x\n"))
            ->call('prepareDataTableImport', 'posts')
            ->assertSet('dataTableImportFields', [
                ['name' => 'title', 'label' => 'Title', 'required' => false],
                ['name' => 'slug', 'label' => 'Summary', 'required' => true],
            ]);
    }

    public function test_a_file_with_two_columns_by_one_name_is_refused_when_it_is_sent(): void
    {
        Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title,slug,title\nA,a,B\n"))
            ->call('prepareDataTableImport', 'posts')
            ->assertHasErrors(['dataTableImportFile'])
            ->assertSet('dataTableImportHeader', [])
            ->assertSet('dataTableImportTable', null);
    }

    public function test_a_field_matched_twice_is_flagged_as_soon_as_the_select_changes(): void
    {
        $test = Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title,name,slug\nHello,Hi,hello\n"))
            ->call('prepareDataTableImport', 'posts')
            ->set('dataTableImportMapping.1', 'title')
            ->assertHasErrors(['dataTableImportMapping.0', 'dataTableImportMapping.1'])
            ->assertHasNoErrors(['dataTableImportMapping.2']);

        $test->set('dataTableImportMapping.1', '')
            ->assertHasNoErrors(['dataTableImportMapping.0', 'dataTableImportMapping.1']);
    }

    public function test_changing_a_select_before_any_file_was_prepared_checks_nothing(): void
    {
        Livewire::test(PostsTable::class)
            ->set('dataTableImportMapping', ['title', 'title'])
            ->assertHasNoErrors();
    }

    public function test_running_an_import_with_a_field_matched_twice_flags_both_selects(): void
    {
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
    }

    public function test_a_rolled_back_import_says_nothing_was_imported(): void
    {
        [$test, $importId] = $this->startImport();

        DataTableStatusStore::finish('import', $importId, ['processed' => 3, 'created' => 0, 'updated' => 0, 'errorCount' => 2, 'rolledBack' => true]);

        $test->call('refreshDataTableImportStatus')
            ->assertSee('Nothing was imported: 2 rows have errors.')
            ->assertDontSee('0 created');
    }

    public function test_a_committed_import_shows_its_counts(): void
    {
        [$test, $importId] = $this->startImport();

        DataTableStatusStore::finish('import', $importId, ['processed' => 3, 'created' => 3, 'updated' => 0, 'errorCount' => 0, 'rolledBack' => false]);

        $test->call('refreshDataTableImportStatus')
            ->assertSee('3 created, 0 updated, 0 with errors.')
            ->assertDontSee('Nothing was imported');
    }

    /**
     * The import id is locked, so it can only come from the server: running an import sets it.
     *
     * @return array{0: Testable, 1: string}
     */
    public function test_the_header_and_fields_read_from_the_file_cannot_be_changed_by_the_client(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(PostsTable::class)->set('dataTableImportHeader', ['id', 'title']);
    }

    public function test_a_file_sent_in_one_tables_modal_is_not_ready_in_anothers(): void
    {
        $test = Livewire::test(TwoExportableTables::class)
            ->call('openDataTableImport', 'drafts')
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"));
        $component = $test->instance();

        $this->assertTrue($component->hasDataTableImportFile($component->drafts()));
        $this->assertFalse($component->hasDataTableImportFile($component->published()));

        $test->call('openDataTableImport', 'published')->assertSet('dataTableImportFile', null);
    }

    public function test_opening_the_import_of_a_table_that_may_not_import_is_forbidden(): void
    {
        Livewire::test(PostsTableImportUnauthorized::class)
            ->call('openDataTableImport', 'posts')
            ->assertForbidden();
    }

    public function test_a_field_guessed_for_two_columns_is_flagged_right_away(): void
    {
        Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', File::createWithContent('posts.csv', "Title,title_\nOne,Two\n"))
            ->call('prepareDataTableImport', 'posts')
            ->assertSet('dataTableImportMapping', ['title', 'title'])
            ->assertHasErrors([
                'dataTableImportMapping.0' => 'This field is already matched to another file column.',
                'dataTableImportMapping.1' => 'This field is already matched to another file column.',
            ]);
    }

    public function test_a_tampered_mapping_value_that_is_not_a_field_name_is_ignored(): void
    {
        Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', File::createWithContent('posts.csv', "title\nOne\n"))
            ->call('prepareDataTableImport', 'posts')
            ->set('dataTableImportMapping', [['title']])
            ->assertHasNoErrors()
            ->call('runDataTableImport', 'posts')
            ->assertHasErrors(['dataTableImportMapping' => 'Match at least one file column to a field.']);
    }

    public function test_an_import_whose_job_never_ran_in_the_request_is_not_swallowed(): void
    {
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

        $this->assertSame(0, Post::count());
    }

    public function test_a_differently_cased_table_key_is_refused(): void
    {
        Bus::fake();

        try {
            Livewire::test(PostsTable::class)->call('openDataTableImport', 'POSTS');
            $this->fail('A differently cased table key was accepted.');
        } catch (LogicException $exception) {
            $this->assertSame('Data table [POSTS] is not defined on the component.', $exception->getMessage());
        }

        Bus::assertNotDispatched(ImportDataTableJob::class);
    }

    protected function startImport(): array
    {
        Bus::fake();

        $test = Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
            ->call('prepareDataTableImport', 'posts')
            ->set('dataTableImportMapping', ['title' => 'title'])
            ->call('runDataTableImport', 'posts');

        return [$test, $test->get('dataTableImportJobs.posts.id')];
    }

    public function test_a_column_without_a_name_is_said_plainly(): void
    {
        Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', File::createWithContent('posts.csv', "title,,slug,,x\nA,1,b,2,c\n"))
            ->call('prepareDataTableImport', 'posts')
            ->assertHasErrors(['dataTableImportFile' => 'Every column of the file needs a name in its first row.']);
    }

    public function test_refreshing_a_table_without_an_import_changes_nothing(): void
    {
        [$test] = $this->startImport();

        $before = $test->get('dataTableImportJobs');

        $test->call('refreshDataTableImportStatus', 'missing')
            ->assertSet('dataTableImportJobs', $before);
    }

    public function test_an_import_needs_a_file_prepared_for_its_table(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('No file was prepared for data table [posts]: call prepareDataTableImport() first.');

        Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "id,title\n1,Hello\n"))
            ->set('dataTableImportMapping', ['id' => 'title'])
            ->call('runDataTableImport', 'posts');
    }

    public function test_an_import_run_in_the_request_logs_no_queue_warning(): void
    {
        Log::spy();
        config(['cache.default' => 'array', 'queue.default' => 'database', 'queue.connections.database' => ['driver' => 'database', 'retry_after' => 90]]);

        Livewire::test(PostsTable::class)
            ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nHello\n"))
            ->call('prepareDataTableImport', 'posts')
            ->call('runDataTableImport', 'posts');

        Log::shouldNotHaveReceived('warning');
    }

    public function test_an_error_report_that_is_gone_is_said_in_the_modal(): void
    {
        Storage::fake('local');
        [$test, $importId] = $this->startImport();

        DataTableStatusStore::finish('import', $importId, ['errorCount' => 1, 'errorReportPath' => 'datatable-imports/pruned.csv']);

        $test->call('refreshDataTableImportStatus')
            ->call('downloadDataTableImportErrors', 'posts')
            ->assertSet('dataTableImportJobs.posts.status.errorReportGone', true)
            ->assertSee('The error report is no longer available.');

        DataTableStatusStore::forget('import', $importId);

        $test->call('downloadDataTableImportErrors', 'posts')
            ->assertSet('dataTableImportJobs.posts.status.status', 'failed');
    }
}

class ImportPriorityPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'))
            ->importable(fn ($config) => $config->field('title', fn ($field) => $field->label('Common Header')));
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

class ImportUnauthorizedPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->importable(fn ($config) => $config->authorize(fn () => false));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class NonImportablePostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'));
    }

    public function render()
    {
        return view('fixtures::posts-table');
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
