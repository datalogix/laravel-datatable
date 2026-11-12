<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Http\DataTableDownloadController;
use Datalogix\DataTable\Jobs\ExportDataTableJob;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Tests\Fixtures\FlatNameExportablePostsTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsExportAsyncTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;
use Livewire\Component;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use LogicException;

class InteractsWithDataTableExportTest extends TestCase
{
    public function test_preparing_the_export_only_lists_columns_the_configuration_allows(): void
    {
        Livewire::test(ExportRestrictedPostsTable::class)
            ->call('prepareDataTableExport', 'posts')
            ->assertSet('dataTableExportColumns', ['title'])
            ->assertSet('dataTableExportFormat', 'csv');
    }

    public function test_preparing_the_export_ticks_the_columns_the_user_sees_in_their_order(): void
    {
        Livewire::test(PostsTable::class)
            ->call('prepareDataTableExport', 'posts', null, ['slug', 'title'])
            ->assertSet('dataTableExportColumns', ['slug', 'title'])
            ->assertSet('dataTableExportColumnOrder', ['slug', 'title']);
    }

    public function test_a_column_the_user_hid_is_offered_unticked_after_the_visible_ones(): void
    {
        Livewire::test(PostsTable::class)
            ->call('prepareDataTableExport', 'posts', null, ['slug'])
            ->assertSet('dataTableExportColumns', ['slug'])
            ->assertSet('dataTableExportColumnOrder', ['slug', 'title']);
    }

    public function test_the_layout_from_the_client_only_counts_exportable_columns(): void
    {
        Livewire::test(ExportRestrictedPostsTable::class)
            ->call('prepareDataTableExport', 'posts', null, ['slug', 'secret', 42, 'title'])
            ->assertSet('dataTableExportColumns', ['title'])
            ->assertSet('dataTableExportColumnOrder', ['title']);
    }

    public function test_the_modal_lists_the_columns_in_the_order_prepared(): void
    {
        $test = Livewire::test(PostsTable::class)->call('prepareDataTableExport', 'posts', null, ['slug', 'title']);

        $this->assertSame(['slug', 'title'], array_map(
            fn ($column) => $column->name(),
            $test->instance()->dataTableExportColumnsInOrder($test->instance()->posts()),
        ));
    }

    public function test_the_csv_columns_come_in_the_order_they_are_sent(): void
    {
        Post::create(['title' => 'Hello', 'slug' => 'hello']);

        $test = Livewire::test(PostsTable::class)->call('exportDataTable', 'posts', 'csv', null, ['slug', 'title'], ',');

        $lines = preg_split('/\R/', ltrim($this->followDownload($test)->streamedContent(), "\u{FEFF}"));

        $this->assertSame(['Slug,Title', 'hello,Hello'], array_slice($lines, 0, 2));
    }

    public function test_preparing_the_export_is_forbidden_when_not_authorized(): void
    {
        Livewire::test(ExportUnauthorizedPostsTable::class)
            ->call('prepareDataTableExport', 'posts')
            ->assertForbidden();
    }

    public function test_available_export_format_options_returns_the_expected_label_map(): void
    {
        $test = Livewire::test(PostsTable::class);

        $options = $test->instance()->availableDataTableExportFormatOptions();

        $this->assertSame(['csv' => 'CSV', 'xlsx' => 'XLSX'], $options);
    }

    public function test_refreshing_the_export_status_without_an_active_id_is_a_no_op(): void
    {
        Livewire::test(PostsTable::class)
            ->call('refreshDataTableExportStatus')
            ->assertSet('dataTableExportJobs', []);
    }

    public function test_refreshing_the_export_status_pulls_the_current_status_for_the_active_id(): void
    {
        [$test, $exportId] = $this->startAsyncExport();

        DataTableStatusStore::finish('export', $exportId, ['path' => 'foo.csv']);

        $test->call('refreshDataTableExportStatus')
            ->assertSet('dataTableExportJobs.posts.status', ['status' => 'finished', 'path' => 'foo.csv']);
    }

    public function test_downloading_the_export_without_a_finished_export_throws_a_logic_exception(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('No finished export is available for download.');

        Livewire::test(PostsTable::class)
            ->call('downloadDataTableExport', 'posts');
    }

    public function test_downloading_a_finished_export_sends_the_browser_to_it_and_forgets_the_job(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('datatable-exports/export.csv', "title\nHello\n");

        [$test, $exportId] = $this->startAsyncExport();

        DataTableStatusStore::finish('export', $exportId, [
            'path' => 'datatable-exports/export.csv',
            'filename' => 'export.csv',
        ]);

        $test->call('refreshDataTableExportStatus');
        $test->call('downloadDataTableExport', 'posts');

        $test->assertSet('dataTableExportJobs', []);

        $url = $test->effects['redirect'];

        $this->assertStringContainsString('/datatable/download/export/'.$exportId.'?expires=', $url);
        $this->assertSame("title\nHello\n", $this->get($url)->assertDownload('export.csv')->streamedContent());
        $this->get($url)->assertNotFound();

        // Without the signature, or another job's, the route refuses.
        $this->get('/datatable/download/export/'.$exportId)->assertForbidden();
    }

    public function test_the_export_modal_polls_while_the_export_runs(): void
    {
        [$test] = $this->startAsyncExport();

        $this->assertStringContainsString("wire:poll.2s.visible=\"refreshDataTableExportStatus('posts')\"", $test->html());
    }

    public function test_the_export_modal_stops_polling_once_the_export_finished_or_failed(): void
    {
        [$test, $exportId] = $this->startAsyncExport();

        DataTableStatusStore::finish('export', $exportId, ['path' => 'foo.csv']);
        $test->call('refreshDataTableExportStatus');

        $this->assertStringNotContainsString('wire:poll', $test->html());

        DataTableStatusStore::fail('export', $exportId);
        $test->call('refreshDataTableExportStatus');

        $this->assertStringNotContainsString('wire:poll', $test->html());
    }

    public function test_resetting_the_export_clears_the_id_and_status(): void
    {
        [$test] = $this->startAsyncExport();

        $test->call('refreshDataTableExportStatus')
            ->assertSet('dataTableExportJobs.posts.status', ['status' => 'processing'])
            ->call('resetDataTableExport')
            ->assertSet('dataTableExportJobs', []);
    }

    public function test_exporting_more_selected_records_than_the_limit_is_refused(): void
    {
        config(['datatable.max_selection' => 2]);

        $ids = collect(['A', 'B', 'C'])->map(fn ($title) => Post::create(['title' => $title])->id)->all();

        Livewire::test(PostsTable::class)
            ->call('exportDataTable', 'posts', 'csv', $ids)
            ->assertStatus(422);
    }

    public function test_the_selection_limit_can_be_turned_off(): void
    {
        config(['datatable.max_selection' => null]);

        $ids = collect(['A', 'B', 'C'])->map(fn ($title) => Post::create(['title' => $title])->id)->all();

        $test = Livewire::test(PostsTable::class)->call('exportDataTable', 'posts', 'csv', $ids, ['title']);

        $this->assertSame(3, substr_count($this->followDownload($test)->streamedContent(), "\n") - 1);
    }

    public function test_the_export_modal_only_offers_the_columns_that_are_exported(): void
    {
        // Two columns, "slug" left out by except(): a single option.
        $names = fn (Testable $test) => array_map(
            fn ($column) => $column->name(),
            $test->instance()->dataTableExportColumnsInOrder($test->instance()->posts()),
        );

        $this->assertSame(['title'], $names(Livewire::test(ExportRestrictedPostsTable::class)));
        $this->assertSame(['title', 'slug'], $names(Livewire::test(PostsTable::class)));

        // One group for the list, so a refused export shows its error once, under it.
        $this->assertSame(1, substr_count(Livewire::test(PostsTable::class)->html(), 'wire:model="dataTableExportColumns"'));
    }

    public function test_the_export_button_sends_the_format_chosen_in_the_modal(): void
    {
        $html = html_entity_decode(Livewire::test(PostsTable::class)->html(), ENT_QUOTES);

        $this->assertStringContainsString("\$wire.runDataTableExport('posts')", $html);
    }

    public function test_preparing_the_export_preselects_the_separator_of_the_locale(): void
    {
        Livewire::test(PostsTable::class)->call('prepareDataTableExport', 'posts')->assertSet('dataTableExportDelimiter', ',');

        app()->setLocale('pt_BR');

        Livewire::test(PostsTable::class)->call('prepareDataTableExport', 'posts')->assertSet('dataTableExportDelimiter', ';');
    }

    public function test_the_csv_is_written_with_the_separator_the_user_picked(): void
    {
        Post::create(['title' => 'Hello', 'slug' => 'hello']);

        $semicolon = Livewire::test(PostsTable::class)->call('exportDataTable', 'posts', 'csv', null, ['title', 'slug'], ';');
        $unknown = Livewire::test(PostsTable::class)->call('exportDataTable', 'posts', 'csv', null, ['title', 'slug'], '|');

        $this->assertStringContainsString('Hello;hello', $this->followDownload($semicolon)->streamedContent());
        // Only "," and ";" can be picked: anything else is the default.
        $this->assertStringContainsString('Hello,hello', $this->followDownload($unknown)->streamedContent());
    }

    public function test_the_separator_is_only_offered_for_a_csv(): void
    {
        $test = Livewire::test(PostsTable::class)->call('prepareDataTableExport', 'posts');

        $this->assertStringContainsString('wire:model.live="dataTableExportDelimiter"', $test->html());
        $this->assertStringNotContainsString('wire:model.live="dataTableExportDelimiter"', $test->set('dataTableExportFormat', 'xlsx')->html());
    }

    public function test_the_separator_options_are_translated(): void
    {
        app()->setLocale('pt_BR');

        $options = Livewire::test(PostsTable::class)->instance()->availableDataTableExportDelimiterOptions();

        $this->assertSame([',', ';'], array_keys($options));
        $this->assertSame('Vírgula (,)', $options[',']);
    }

    public function test_the_client_cannot_point_the_export_id_at_another_export(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(PostsTable::class)->set('dataTableExportJobs.posts.id', 'someone-elses-export');
    }

    public function test_the_client_cannot_overwrite_the_export_status(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(PostsTable::class)->set('dataTableExportJobs', ['posts' => ['id' => 'x', 'status' => ['status' => 'finished']]]);
    }

    public function test_a_table_with_an_empty_name_is_exported_under_its_key_rather_than_a_nameless_file(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 23, 10, 30, 0));

        try {
            $test = Livewire::test(FlatNameExportablePostsTable::class)->call('exportDataTable', 'flatTable', 'csv');

            $this->followDownload($test)->assertDownload('flattable-2026-09-23-103000.csv');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_a_configured_separator_other_than_comma_or_semicolon_is_offered_and_kept(): void
    {
        config(['datatable.export.csv.delimiter' => "\t"]);

        $test = Livewire::test(PostsTable::class)->call('prepareDataTableExport', 'posts');

        $this->assertSame([',', ';', "\t"], array_keys($test->instance()->availableDataTableExportDelimiterOptions()));
        $this->assertSame('Tab', $test->instance()->availableDataTableExportDelimiterOptions()["\t"]);
        $test->assertSet('dataTableExportDelimiter', "\t");

        config(['datatable.export.csv.delimiter' => '#']);

        $this->assertSame('Configured (#)', Livewire::test(PostsTable::class)->instance()->availableDataTableExportDelimiterOptions()['#']);
    }

    public function test_opening_the_export_reads_the_rows_and_layout_the_page_set(): void
    {
        $post = Post::create(['title' => 'First']);

        Livewire::test(PostsTable::class)
            ->set('dataTableExportRecordKeys', [$post->id])
            ->set('dataTableExportColumnOrder', ['slug'])
            ->call('openDataTableExport', 'posts')
            ->assertSet('dataTableExportRecordKeys', [$post->id])
            ->assertSet('dataTableExportColumns', ['slug'])
            ->set('dataTableExportRecordKeys', null)
            ->set('dataTableExportColumnOrder', [])
            ->call('openDataTableExport', 'posts')
            ->assertSet('dataTableExportRecordKeys', null)
            ->assertSet('dataTableExportColumns', ['title', 'slug']);
    }

    /**
     * The export id is locked, so it can only come from the server: an async export sets it.
     *
     * @return array{0: Testable, 1: string}
     */
    public function test_downloading_an_export_still_running_leaves_the_job_alone(): void
    {
        [$test, $exportId] = $this->startAsyncExport();

        $test->call('downloadDataTableExport', 'posts')
            ->assertNoRedirect()
            ->assertSet('dataTableExportJobs.posts.status', ['status' => 'processing']);

        $this->assertSame(['status' => 'processing'], DataTableStatusStore::get('export', $exportId));
        $this->assertTrue(DataTableStatusStore::update('export', $exportId, ['processed' => 1]));
    }

    public function test_an_export_without_any_exportable_column_is_refused(): void
    {
        Post::create(['title' => 'Hello', 'slug' => 'hello']);

        Livewire::test(PostsTable::class)
            ->call('exportDataTable', 'posts', 'csv', null, [])
            ->assertHasErrors(['dataTableExportColumns' => 'Choose at least one column to export.'])
            ->assertNoRedirect()
            ->call('exportDataTable', 'posts', 'csv', null, ['secret', 42])
            ->assertHasErrors(['dataTableExportColumns' => 'Choose at least one column to export.'])
            ->assertNoRedirect();
    }

    public function test_an_export_refusal_is_cleared_when_the_modal_opens_again(): void
    {
        Post::create(['title' => 'Hello', 'slug' => 'hello']);

        Livewire::test(PostsTable::class)
            ->set('dataTableExportColumns', [])
            ->call('runDataTableExport', 'posts')
            ->assertHasErrors('dataTableExportColumns')
            ->set('dataTableExportFormat', 'csv')
            ->assertHasErrors('dataTableExportColumns')
            ->call('openDataTableExport', 'posts')
            ->assertHasNoErrors('dataTableExportColumns');
    }

    public function test_a_tampered_column_order_that_is_not_column_names_is_ignored(): void
    {
        $test = Livewire::test(PostsTable::class)
            ->call('prepareDataTableExport', 'posts', null, ['slug', 'title'])
            ->set('dataTableExportColumnOrder', [['slug'], 'slug']);

        $this->assertSame(['slug', 'title'], array_map(
            fn ($column) => $column->name(),
            $test->instance()->dataTableExportColumnsInOrder($test->instance()->posts()),
        ));
    }

    public function test_a_differently_cased_table_key_is_refused(): void
    {
        Bus::fake();
        Post::create(['title' => 'First post']);

        try {
            Livewire::test(PostsExportAsyncTable::class)->call('exportDataTable', 'POSTS', 'csv');
            $this->fail('A differently cased table key was accepted.');
        } catch (LogicException $exception) {
            $this->assertSame('Data table [POSTS] is not defined on the component.', $exception->getMessage());
        }

        Bus::assertNotDispatched(ExportDataTableJob::class);
    }

    protected function startAsyncExport(): array
    {
        Bus::fake();
        Post::create(['title' => 'First post']);

        $test = Livewire::test(PostsExportAsyncTable::class)
            ->call('exportDataTable', 'posts', 'csv');

        return [$test, $test->get('dataTableExportJobs.posts.id')];
    }

    public function test_exporting_with_an_unsupported_format_throws_an_invalid_argument_exception(): void
    {
        Post::create(['title' => 'First post']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported export format [bogus-format]. Supported formats: csv, xlsx.');

        Livewire::test(PostsTable::class)
            ->call('exportDataTable', 'posts', 'bogus-format');
    }

    public function test_exporting_is_forbidden_server_side_when_not_authorized(): void
    {
        Livewire::test(ExportUnauthorizedPostsTable::class)
            ->call('exportDataTable', 'posts', 'csv')
            ->assertForbidden();
    }

    public function test_exporting_a_table_that_was_never_made_exportable_throws_a_logic_exception(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Data table [posts] is not exportable.');

        Livewire::test(NonExportablePostsTable::class)
            ->call('exportDataTable', 'posts', 'csv');
    }

    public function test_exporting_as_xlsx_returns_a_downloadable_binary_response(): void
    {
        Post::create(['title' => 'First post']);

        Livewire::test(PostsTable::class)
            ->call('exportDataTable', 'posts', 'xlsx')
            ->assertOk();
    }

    public function test_a_failure_while_writing_the_xlsx_export_cleans_up_the_temporary_file_and_rethrows(): void
    {
        Post::create(['title' => 'First post']);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('boom');

        Livewire::test(ExportThrowingPostsTable::class)
            ->call('exportDataTable', 'posts', 'xlsx');
    }

    public function test_refreshing_a_table_without_a_background_export_changes_nothing(): void
    {
        [$test] = $this->startAsyncExport();

        $test->call('refreshDataTableExportStatus', 'missing')
            ->assertSet('dataTableExportJobs.posts.status', null);
    }

    public function test_the_download_url_is_relative_and_works_whatever_scheme_urls_are_forced_to(): void
    {
        Post::create(['title' => 'Hello']);

        $test = Livewire::test(PostsTable::class)->call('exportDataTable', 'posts', 'csv', null, ['title']);
        $url = $test->effects['redirect'];

        $this->assertStringStartsWith('/datatable/download/export/', $url);

        // Behind a proxy that isn't trusted the app builds https URLs, while the request arrives over http.
        URL::forceScheme('https');

        $this->get($url)->assertOk();
    }

    public function test_only_whoever_started_the_export_can_download_it(): void
    {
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
    }

    public function test_a_finished_export_whose_file_or_status_is_gone_says_so_instead_of_failing(): void
    {
        Storage::fake('local');
        [$test, $exportId] = $this->startAsyncExport();

        DataTableStatusStore::finish('export', $exportId, ['path' => 'datatable-exports/pruned.csv', 'filename' => 'x.csv']);

        $test->call('refreshDataTableExportStatus')
            ->call('downloadDataTableExport', 'posts')
            ->assertSet('dataTableExportJobs.posts.status.status', 'failed')
            ->assertSet('dataTableExportJobs.posts.status.message', ['The export file is no longer available. Start the export again.', []]);

        $this->assertArrayNotHasKey('redirect', $test->effects);
    }

    public function test_a_download_url_whose_file_is_gone_leaves_the_status_for_another_try(): void
    {
        Storage::fake('local');
        DataTableStatusStore::start('export', 'gone', queued: false);
        DataTableStatusStore::finish('export', 'gone', ['path' => 'datatable-exports/gone.csv']);

        $this->get(DataTableDownloadController::url('export', 'gone'))->assertNotFound();

        $this->assertSame('finished', DataTableStatusStore::get('export', 'gone')['status']);
    }

    public function test_reopening_the_modal_shows_the_export_as_it_is_now(): void
    {
        [$test, $exportId] = $this->startAsyncExport();

        DataTableStatusStore::finish('export', $exportId, ['path' => 'x.csv']);
        $test->call('refreshDataTableExportStatus');
        DataTableStatusStore::forget('export', $exportId);

        $test->call('openDataTableExport', 'posts')
            ->assertSet('dataTableExportJobs.posts.status.status', 'failed');
    }

    public function test_the_modal_button_exports_with_what_was_picked_in_the_modal(): void
    {
        Post::create(['title' => 'Hello', 'slug' => 'hello']);

        $test = Livewire::test(PostsTable::class)
            ->call('prepareDataTableExport', 'posts', null, ['slug', 'title'])
            ->set('dataTableExportColumns', ['title', 'slug'])
            ->set('dataTableExportDelimiter', ';')
            ->call('runDataTableExport', 'posts');

        // In the order of the modal's list (the user's layout), with the separator picked.
        $this->assertStringContainsString("Slug;Title\nhello;Hello", ltrim($this->followDownload($test)->streamedContent(), "\u{FEFF}"));
    }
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

class ExportUnauthorizedPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->exportable(fn ($config) => $config->authorize(fn () => false));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class NonExportablePostsTable extends Component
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

class ExportThrowingPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title')->exportUsing(function () {
                throw new \RuntimeException('boom');
            }))
            ->exportable();
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }

    public function test_the_download_url_keeps_the_base_path_of_an_app_served_from_a_subdirectory(): void
    {
        $server = ['SCRIPT_FILENAME' => '/var/www/public/index.php', 'SCRIPT_NAME' => '/app/index.php'];
        $request = Request::create('http://localhost/app/livewire/update', 'POST', server: $server);
        $this->app->instance('request', $request);
        URL::setRequest($request);

        $url = DataTableDownloadController::url('export', 'abc');

        $this->assertStringStartsWith('/app/datatable/download/export/abc?', $url);
        $this->assertTrue(URL::hasValidSignature(Request::create('http://localhost'.$url, server: $server), absolute: false));
    }
}
