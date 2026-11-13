<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsActionsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsAuthorizedActionsTable;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Livewire\Component;
use Livewire\Livewire;
use LogicException;

class InteractsWithDataTableBulkActionsTest extends TestCase
{
    public function test_running_a_bulk_action_passes_all_the_selected_records_to_the_callback(): void
    {
        $first = Post::create(['title' => 'First post']);
        $second = Post::create(['title' => 'Second post']);
        Post::create(['title' => 'Untouched post']);

        Livewire::test(PostsActionsTable::class)
            ->call('runDataTableBulkAction', 'actionsTable', 'delete', [$first->id, $second->id])
            ->assertReturned(2);

        $this->assertSame(1, Post::count());
        $this->assertSame('Untouched post', Post::sole()->title);
    }

    public function test_running_a_bulk_action_without_keys_takes_the_selection_the_bulk_bar_set(): void
    {
        $first = Post::create(['title' => 'First post']);
        Post::create(['title' => 'Untouched post']);

        Livewire::test(PostsActionsTable::class)
            ->set('dataTableBulkRecordKeys', [$first->id])
            ->call('runDataTableBulkAction', 'actionsTable', 'delete')
            ->assertReturned(1);

        $this->assertSame('Untouched post', Post::sole()->title);
    }

    public function test_the_selection_the_bulk_bar_set_is_forgotten_once_the_action_ran(): void
    {
        $first = Post::create(['title' => 'First post']);

        Livewire::test(PostsActionsTable::class)
            ->set('dataTableBulkRecordKeys', [$first->id])
            ->set('dataTableBulkAllMatching', true)
            ->call('runDataTableBulkAction', 'actionsTable', 'delete')
            ->assertSet('dataTableBulkRecordKeys', [])
            ->assertSet('dataTableBulkAllMatching', false);
    }

    public function test_a_bulk_action_without_keys_and_no_selection_set_is_not_found(): void
    {
        Post::create(['title' => 'First post']);

        Livewire::test(PostsActionsTable::class)
            ->call('runDataTableBulkAction', 'actionsTable', 'delete')
            ->assertNotFound();

        $this->assertSame(1, Post::count());
    }

    public function test_running_an_unknown_bulk_action_throws_a_logic_exception(): void
    {
        $post = Post::create(['title' => 'First post']);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Data table [actionsTable] has no bulk action named [missing].');

        Livewire::test(PostsActionsTable::class)
            ->call('runDataTableBulkAction', 'actionsTable', 'missing', [$post->id]);
    }

    public function test_running_a_bulk_action_with_no_selected_records_is_not_found(): void
    {
        Livewire::test(PostsActionsTable::class)
            ->call('runDataTableBulkAction', 'actionsTable', 'delete', [])
            ->assertNotFound();
    }

    public function test_running_a_bulk_action_with_only_nonexistent_record_keys_is_not_found(): void
    {
        Livewire::test(PostsActionsTable::class)
            ->call('runDataTableBulkAction', 'actionsTable', 'delete', [999999])
            ->assertNotFound();
    }

    public function test_the_confirm_message_is_returned_when_the_bulk_action_has_one_configured(): void
    {
        $post = Post::create(['title' => 'First post']);

        Livewire::test(PostsActionsTable::class)
            ->call('resolveDataTableBulkConfirmMessage', 'actionsTable', 'delete', [$post->id])
            ->assertReturned('Are you sure you want to delete these records?');
    }

    public function test_the_confirm_message_is_null_when_the_bulk_action_has_none_configured(): void
    {
        $post = Post::create(['title' => 'First post']);

        Livewire::test(PostsActionsTable::class)
            ->call('resolveDataTableBulkConfirmMessage', 'actionsTable', 'export', [$post->id])
            ->assertReturned(null);
    }

    public function test_requesting_a_confirm_message_for_an_unknown_bulk_action_throws_a_logic_exception(): void
    {
        $post = Post::create(['title' => 'First post']);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Data table [actionsTable] has no bulk action named [missing].');

        Livewire::test(PostsActionsTable::class)
            ->call('resolveDataTableBulkConfirmMessage', 'actionsTable', 'missing', [$post->id]);
    }

    public function test_requesting_a_confirm_message_with_no_selected_records_is_not_found(): void
    {
        Livewire::test(PostsActionsTable::class)
            ->call('resolveDataTableBulkConfirmMessage', 'actionsTable', 'delete', [])
            ->assertNotFound();
    }

    public function test_a_fixed_confirm_message_does_not_load_the_selected_records(): void
    {
        $post = Post::create(['title' => 'First post']);
        $test = Livewire::test(PostsActionsTable::class);

        DB::enableQueryLog();

        $test->call('resolveDataTableBulkConfirmMessage', 'actionsTable', 'delete', [$post->id])
            ->assertReturned('Are you sure you want to delete these records?');

        // The call also re-renders the table (a count and a page of rows); only the lookup of the
        // selected keys filters by them.
        $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => str_contains($sql, '" in ('));

        $this->assertCount(1, $queries);
        $this->assertStringStartsWith('select exists', $queries->first());
    }

    public function test_a_fixed_confirm_message_still_refuses_keys_that_match_no_record(): void
    {
        Livewire::test(PostsActionsTable::class)
            ->call('resolveDataTableBulkConfirmMessage', 'actionsTable', 'delete', [999999])
            ->assertNotFound();
    }

    public function test_a_confirm_closure_still_receives_the_selected_records(): void
    {
        $first = Post::create(['title' => 'A']);
        $second = Post::create(['title' => 'B']);

        Livewire::test(PostsAuthorizedActionsTable::class)
            ->call('resolveDataTableBulkConfirmMessage', 'actionsTable', 'archive', [$first->id, $second->id])
            ->assertReturned('Archive 2?');
    }

    public function test_a_confirm_closure_refuses_keys_that_match_no_record(): void
    {
        Livewire::test(PostsAuthorizedActionsTable::class)
            ->call('resolveDataTableBulkConfirmMessage', 'actionsTable', 'archive', [999999])
            ->assertNotFound();
    }

    public function test_a_bulk_action_with_a_fixed_or_no_message_confirms_without_asking_the_server(): void
    {
        $html = html_entity_decode(Livewire::test(PostsActionsTable::class)->html(), ENT_QUOTES);

        $this->assertStringContainsString(
            "askConfirm('Are you sure you want to delete these records?', () => (\$wire.\$set('dataTableBulkRecordKeys', selectedIds, false), \$wire.\$set('dataTableBulkAllMatching', allMatching, false), \$wire.runDataTableBulkAction('actionsTable', 'delete')).then(() => resetSelection()), false)",
            $html,
        );
        $this->assertStringContainsString(
            "askConfirm(null, () => (\$wire.\$set('dataTableBulkRecordKeys', selectedIds, false), \$wire.\$set('dataTableBulkAllMatching', allMatching, false), \$wire.runDataTableBulkAction('actionsTable', 'export')).then(() => resetSelection()), false)",
            $html,
        );
        $this->assertStringNotContainsString('resolveDataTableBulkConfirmMessage', $html);
        $this->assertStringContainsString('wire:target="runDataTableBulkAction(\'actionsTable\', \'delete\')"', $html);
    }

    public function test_a_bulk_action_with_a_confirm_or_authorize_closure_asks_the_server_first(): void
    {
        $html = html_entity_decode(Livewire::test(PostsAuthorizedActionsTable::class)->html(), ENT_QUOTES);

        $this->assertStringContainsString(
            "(\$wire.\$set('dataTableBulkRecordKeys', selectedIds, false), \$wire.\$set('dataTableBulkAllMatching', allMatching, false), \$wire.resolveDataTableBulkConfirmMessage('actionsTable', 'archive')).then((message) => askConfirm(message, () => (\$wire.\$set('dataTableBulkRecordKeys', selectedIds, false), \$wire.\$set('dataTableBulkAllMatching', allMatching, false), \$wire.runDataTableBulkAction('actionsTable', 'archive')).then(() => resetSelection()), false))",
            $html,
        );
        $this->assertStringContainsString('wire:target="runDataTableBulkAction(\'actionsTable\', \'archive\'), resolveDataTableBulkConfirmMessage(\'actionsTable\', \'archive\')"', $html);
    }

    public function test_select_all_runs_the_bulk_action_on_every_matching_record_across_pages(): void
    {
        foreach (range(1, 20) as $i) {
            Post::create(['title' => "Post {$i}"]);
        }

        // The table shows 15 per page: select all takes the 20 of both pages.
        Livewire::test(PostsActionsTable::class)
            ->call('runDataTableBulkAction', 'actionsTable', 'export', [], true)
            ->assertReturned(20);
    }

    public function test_select_all_follows_the_current_search_and_filters(): void
    {
        Post::create(['title' => 'Keep me']);
        Post::create(['title' => 'Keep me too']);
        Post::create(['title' => 'Other']);

        Livewire::withQueryParams(['search' => ['actionsTable' => 'keep']])
            ->test(PostsActionsTable::class)
            ->call('runDataTableBulkAction', 'actionsTable', 'delete', [], true)
            ->assertReturned(2);

        $this->assertSame(['Other'], Post::pluck('title')->all());
    }

    public function test_select_all_with_nothing_matching_is_refused(): void
    {
        Livewire::test(PostsActionsTable::class)->call('runDataTableBulkAction', 'actionsTable', 'export', [], true)
            ->assertNotFound();
    }

    public function test_select_all_past_the_selection_limit_is_refused(): void
    {
        foreach (['A', 'B', 'C'] as $title) {
            Post::create(['title' => $title]);
        }

        Livewire::test(PostsAuthorizedActionsTable::class)
            ->call('runDataTableBulkAction', 'actionsTable', 'archive', [], true)
            ->assertStatus(422);
    }

    public function test_select_all_without_a_selection_limit_hands_the_records_over_lazily(): void
    {
        foreach (['C', 'A', 'B'] as $title) {
            Post::create(['title' => $title]);
        }

        Livewire::withQueryParams(['sort' => ['posts' => 'title']])
            ->test(PostsBulkTableWithoutSelectionLimit::class)
            ->call('runDataTableBulkAction', 'posts', 'archive', [], true)
            ->assertReturned([LazyCollection::class, 3]);

        $this->assertSame(['archived', 'archived', 'archived'], Post::pluck('slug')->all());
    }

    public function test_select_all_without_a_selection_limit_is_still_authorized_record_by_record(): void
    {
        Post::create(['title' => 'A']);
        Post::create(['title' => 'Locked']);

        Livewire::test(PostsBulkTableWithoutSelectionLimit::class)
            ->call('runDataTableBulkAction', 'posts', 'archive', [], true)
            ->assertForbidden();

        $this->assertSame([null, null], Post::pluck('slug')->all());
    }

    public function test_select_all_within_a_selection_limit_loads_a_collection(): void
    {
        Post::create(['title' => 'A']);

        $builder = DataTableBuilder::make(key: 'posts')->for(Post::class)->column(TextColumn::make('title'));

        $this->assertInstanceOf(Collection::class, $builder->maxSelection(5)->matchingRecords(DataTableState::fromArray([])));
        $this->assertInstanceOf(LazyCollection::class, $builder->maxSelection(null)->matchingRecords(DataTableState::fromArray([])));
    }

    public function test_select_all_gets_the_confirm_message_for_every_matching_record(): void
    {
        Post::create(['title' => 'A']);
        Post::create(['title' => 'B']);

        Livewire::test(PostsAuthorizedActionsTable::class)
            ->call('resolveDataTableBulkConfirmMessage', 'actionsTable', 'archive', [], true)
            ->assertReturned('Archive 2?');

        Livewire::test(PostsActionsTable::class)
            ->call('resolveDataTableBulkConfirmMessage', 'actionsTable', 'delete', [], true)
            ->assertReturned('Are you sure you want to delete these records?');
    }

    public function test_the_bulk_bar_offers_select_all_only_when_more_records_match_than_the_page_shows(): void
    {
        foreach (range(1, 16) as $i) {
            Post::create(['title' => "Post {$i}"]);
        }

        $html = html_entity_decode(Livewire::test(PostsActionsTable::class)->html(), ENT_QUOTES);
        $this->assertStringContainsString('Select all :count results', $html);
        $this->assertStringContainsString('selectedIds.length === 15', $html);

        Post::query()->limit(1)->delete();

        $html = html_entity_decode(Livewire::test(PostsActionsTable::class)->html(), ENT_QUOTES);
        $this->assertStringNotContainsString('Select all :count results', $html);
    }

    public function test_the_selected_count_is_put_into_the_translated_text_on_the_client(): void
    {
        app()->setLocale('pt_BR');
        Post::create(['title' => 'A']);

        $html = html_entity_decode(Livewire::test(PostsActionsTable::class)->html(), ENT_QUOTES);

        $this->assertStringContainsString("(selectedIds.length === 1 ? '__COUNT__ selecionado' : '__COUNT__ selecionados').replace('__COUNT__', selectedIds.length)", $html);
    }
}

class PostsBulkTableWithoutSelectionLimit extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title')->sortable())
            ->maxSelection(null)
            ->bulkAction(
                BulkAction::make('archive')
                    ->call('archiveSelected')
                    ->authorize(fn (Enumerable $records): bool => $records->every(fn (Post $post): bool => $post->title !== 'Locked'))
            );
    }

    /**
     * @return array{0: class-string, 1: int}
     */
    public function archiveSelected(Enumerable $records): array
    {
        $records->each(fn (Post $post) => $post->update(['slug' => 'archived']));

        return [$records::class, $records->count()];
    }

    public function render()
    {
        return '<div>{{ $this->posts() }}</div>';
    }
}
