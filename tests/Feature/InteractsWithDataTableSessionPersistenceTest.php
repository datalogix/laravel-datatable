<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithFilterableColumn;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithoutPersistState;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

/**
 * The URL keeps sorts, page, per-page, search and filters bookmarkable and shareable; the session is an
 * extra layer under it, so a fresh visit that brings nothing of the table in its URL comes back the way the
 * user left it instead of resetting to defaults. A URL that brings any of it is taken alone.
 *
 * What actually drives the table (the query, the rows, the page shown) is dataTableStates, resolved fresh
 * on every render — that's what these tests check. The URL-bound properties (page, filters, ...) are left
 * untouched when a value comes from the session, on purpose: restoring what the user had is not the same
 * as rewriting the address bar on every visit.
 *
 * PostsTable's builder has no explicit name, so it defaults to its key ("posts"): dataTableStates nests
 * everything under that, e.g. `dataTableStates.posts.page`.
 */
class InteractsWithDataTableSessionPersistenceTest extends TestCase
{
    public function test_persist_state_is_on_by_default(): void
    {
        $this->createPosts(40);

        session([$this->dataTableSessionKey(PostsTable::class) => ['page' => 3]]);

        Livewire::test(PostsTable::class)
            ->assertSet('dataTableStates.posts.page', 3);
    }

    public function test_persist_state_can_be_disabled_through_config(): void
    {
        config(['datatable.persist_state' => false]);

        $this->createPosts(40);

        session([$this->dataTableSessionKey(PostsTable::class) => ['page' => 3]]);

        Livewire::test(PostsTable::class)
            ->assertSet('dataTableStates.posts.page', 1);
    }

    public function test_persist_state_can_be_disabled_per_table(): void
    {
        $this->createPosts(40);

        session([$this->dataTableSessionKey(PostsTableWithoutPersistState::class) => ['page' => 3]]);

        Livewire::test(PostsTableWithoutPersistState::class)
            ->assertSet('dataTableStates.posts.page', 1);
    }

    public function test_a_table_that_opts_out_never_writes_to_the_session(): void
    {
        Livewire::test(PostsTableWithoutPersistState::class)
            ->set('dataTableStates.posts.page', 4);

        $this->assertNull(session($this->dataTableSessionKey(PostsTableWithoutPersistState::class)));
    }

    public function test_a_fresh_visit_restores_the_page_from_the_session(): void
    {
        $this->createPosts(40);

        session([$this->dataTableSessionKey(PostsTable::class) => ['page' => 3]]);

        Livewire::test(PostsTable::class)
            ->assertSet('dataTableStates.posts.page', 3);
    }

    public function test_a_fresh_visit_restores_the_per_page_from_the_session(): void
    {
        session([$this->dataTableSessionKey(PostsTable::class) => ['perPage' => 30]]);

        Livewire::test(PostsTable::class)
            ->assertSet('dataTableStates.posts.perPage', 30);
    }

    public function test_a_fresh_visit_restores_the_search_from_the_session(): void
    {
        session([$this->dataTableSessionKey(PostsTable::class) => ['search' => 'hello']]);

        Livewire::test(PostsTable::class)
            ->assertSet('dataTableStates.posts.search', 'hello');
    }

    public function test_a_fresh_visit_restores_the_sort_from_the_session(): void
    {
        session([$this->dataTableSessionKey(PostsTable::class) => ['sorts' => ['title' => 'desc']]]);

        Livewire::test(PostsTable::class)
            ->assertSet('dataTableStates.posts.sorts', ['title' => 'desc']);
    }

    public function test_a_fresh_visit_restores_the_filters_from_the_session(): void
    {
        session([$this->dataTableSessionKey(PostsTableWithFilterableColumn::class) => ['filters' => ['slug' => 'hello']]]);

        Livewire::test(PostsTableWithFilterableColumn::class)
            ->assertSet('dataTableStates.posts.filters', ['slug' => 'hello']);
    }

    public function test_the_url_wins_over_the_session_when_both_carry_a_page(): void
    {
        // Both pages must stay within the paginator's valid range (40 posts / 15 per page = 3 pages), or
        // the paginator's own out-of-range clamping — unrelated to this test — would decide the outcome.
        $this->createPosts(40);

        session([$this->dataTableSessionKey(PostsTable::class) => ['page' => 2]]);

        Livewire::withQueryParams(['page' => ['posts' => 3]])
            ->test(PostsTable::class)
            ->assertSet('dataTableStates.posts.page', 3);
    }

    public function test_a_search_from_the_url_other_than_the_sessions_starts_on_the_first_page(): void
    {
        $this->createPosts(40);

        session([$this->dataTableSessionKey(PostsTable::class) => ['page' => 2, 'search' => 'Post']]);

        Livewire::withQueryParams(['search' => ['posts' => 'Post 1']])
            ->test(PostsTable::class)
            ->assertSet('dataTableStates.posts.page', 1);
    }

    public function test_filters_from_the_url_other_than_the_sessions_start_on_the_first_page(): void
    {
        session([$this->dataTableSessionKey(PostsTableWithFilterableColumn::class) => ['page' => 2, 'filters' => ['slug' => 'from-session']]]);

        Livewire::withQueryParams(['filters' => ['posts' => ['slug' => 'from-url']]])
            ->test(PostsTableWithFilterableColumn::class)
            ->assertSet('dataTableStates.posts.page', 1);
    }

    public function test_the_url_wins_over_the_session_when_both_carry_filters(): void
    {
        session([$this->dataTableSessionKey(PostsTableWithFilterableColumn::class) => ['filters' => ['slug' => 'from-session']]]);

        Livewire::withQueryParams(['filters' => ['posts' => ['slug' => 'from-url']]])
            ->test(PostsTableWithFilterableColumn::class)
            ->assertSet('dataTableStates.posts.filters', ['slug' => 'from-url']);
    }

    public function test_paging_writes_the_new_page_to_the_session(): void
    {
        $this->createPosts(40);

        Livewire::test(PostsTable::class)
            ->call('pageNamedDataTableBy', 'posts', 2);

        $this->assertSame(2, session($this->dataTableSessionKey(PostsTable::class).'.page'));
    }

    public function test_the_session_keeps_the_page_shown_when_one_past_the_last_is_clamped(): void
    {
        $this->createPosts(40);

        Livewire::test(PostsTable::class)
            ->call('pageNamedDataTableBy', 'posts', 9)
            ->assertSet('dataTableStates.posts.page', 3);

        $this->assertSame(3, session($this->dataTableSessionKey(PostsTable::class).'.page'));
    }

    public function test_two_components_with_a_same_named_table_do_not_share_their_session_state(): void
    {
        $this->createPosts(40);

        Livewire::test(PostsTable::class)
            ->call('pageNamedDataTableBy', 'posts', 3);

        Livewire::test(PostsTableWithFilterableColumn::class)
            ->assertSet('dataTableStates.posts.page', 1);

        $this->assertSame(3, session($this->dataTableSessionKey(PostsTable::class).'.page'));
        $this->assertSame(1, session($this->dataTableSessionKey(PostsTableWithFilterableColumn::class).'.page'));
    }

    public function test_changing_the_per_page_writes_it_to_the_session(): void
    {
        Livewire::test(PostsTable::class)
            ->set('dataTableStates.posts.perPage', 30);

        $this->assertSame(30, session($this->dataTableSessionKey(PostsTable::class).'.perPage'));
    }

    public function test_changing_a_filter_writes_it_to_the_session(): void
    {
        Livewire::test(PostsTableWithFilterableColumn::class)
            ->set('dataTableStates.posts.filters.slug', 'hello');

        $this->assertSame(['slug' => 'hello'], session($this->dataTableSessionKey(PostsTableWithFilterableColumn::class).'.filters'));
    }

    public function test_clearing_a_filter_in_the_same_tab_is_not_reverted_by_a_stale_session_value(): void
    {
        session([$this->dataTableSessionKey(PostsTableWithFilterableColumn::class) => ['filters' => ['slug' => 'from-session']]]);

        $test = Livewire::test(PostsTableWithFilterableColumn::class)
            ->assertSet('dataTableStates.posts.filters', ['slug' => 'from-session']);

        // A filter cleared to '' is how the filter input itself reports "empty" back to the state.
        $test->set('dataTableStates.posts.filters.slug', '');

        $test->assertSet('dataTableStates.posts.filters.slug', '');

        $this->assertSame(['slug' => ''], session($this->dataTableSessionKey(PostsTableWithFilterableColumn::class).'.filters'));
    }

    public function test_a_restored_sort_page_and_per_page_survive_the_next_request(): void
    {
        $this->createPosts(40);

        session([$this->dataTableSessionKey(PostsTable::class) => ['page' => 3, 'perPage' => 10, 'sorts' => ['title' => 'desc']]]);

        Livewire::test(PostsTable::class)
            ->assertSet('dataTableStates.posts.page', 3)
            ->call('$refresh')
            ->assertSet('dataTableStates.posts.page', 3)
            ->assertSet('dataTableStates.posts.perPage', 10)
            ->assertSet('dataTableStates.posts.sorts', ['title' => 'desc']);

        $this->assertSame(
            ['sorts' => ['title' => 'desc'], 'page' => 3, 'perPage' => 10],
            array_intersect_key(session($this->dataTableSessionKey(PostsTable::class)), array_flip(['sorts', 'page', 'perPage'])),
        );
    }

    protected function createPosts(int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            Post::create(['title' => "Post {$i}"]);
        }
    }

    public function test_a_saved_sort_on_a_column_that_is_no_longer_sortable_gives_way_to_the_default(): void
    {
        session([$this->dataTableSessionKey(PostsTable::class) => ['sorts' => ['slug' => 'desc']]]);

        Livewire::test(PostsTable::class)
            ->assertSet('dataTableStates.posts.sorts', []);
    }
}
