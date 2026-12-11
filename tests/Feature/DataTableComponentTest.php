<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Support\DataTableScript;
use Datalogix\DataTable\Tests\Fixtures\FlatNamePostsTable;
use Datalogix\DataTable\Tests\Fixtures\MultiplePostsTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithSlotsAndAttributes;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Js;
use Livewire\Component;
use Livewire\Livewire;

use function Livewire\store;

uses(TestCase::class, RendersTallKitStubs::class);

test('the component attributes go on the wrapper with its class merged', function () {
    Livewire::test(PostsTableWithSlotsAndAttributes::class)
        ->assertSeeHtml('class="relative space-y-4 mt-4"')
        ->assertSeeHtml('data-testid="posts-table"');
});

test('the wrapper keeps its own class without component attributes', function () {
    Livewire::test(PostsTable::class)
        ->assertSeeHtml('class="relative space-y-4"')
        ->assertDontSeeHtml('data-testid=');
});

test('the header and actions slots are rendered with their attributes', function () {
    Livewire::test(PostsTableWithSlotsAndAttributes::class)
        ->assertSeeHtml('<div class="mb-4"><h2>Posts header</h2></div>')
        ->assertSeeHtml('<div class="ms-auto"><a href="/posts/create">New post</a></div>');
});

test('an x data on the tag is dropped so the tables own stays the only one', function () {
    $html = Livewire::test(PostsTableWithOwnXData::class)
        ->assertSeeHtml('data-testid="posts-table"')
        ->html();

    $this->assertStringNotContainsString('mine: 1', $html);
    expect(substr_count($html, 'datalogixDataTable('))->toBe(1);
});

test('the alpine component reaches the page once through livewire assets whatever the number of tables', function () {
    foreach ([PostsTable::class, MultiplePostsTable::class] as $component) {
        $assets = store(Livewire::test($component)->instance())->get('assets');

        expect($assets)->toHaveCount(1)
            ->and(reset($assets))->toContain(DataTableScript::contents())
            ->toContain("window.Alpine.data('datalogixDataTable'");
    }
});

test('the alpine component script carries the apps csp nonce when it has one', function () {
    expect(store(Livewire::test(PostsTable::class)->instance())->get('assets'))
        ->each->toMatch('/^\s*<script>\n/');

    Vite::useCspNonce('n0nce"');

    expect(store(Livewire::test(PostsTable::class)->instance())->get('assets'))
        ->each->toMatch('/^\s*<script nonce="n0nce&quot;">\n/');
});

test('a builder without columns renders nothing', function () {
    $html = componentHtml(PostsTableWithoutColumns::class);

    $this->assertStringNotContainsString('<tk:table', $html);
    $this->assertStringNotContainsString('relative space-y-4', $html);
});

test('the builders own attributes go on the table', function () {
    $this->assertStringContainsString('data-role="posts-grid"', tag(componentHtml(PostsTableWithBulkActionAndAttributes::class), 'table'));
});

test('rows can be selected only in a table with bulk actions', function () {
    $this->assertStringContainsString('row-selection="row-selection"', tag(componentHtml(PostsTableWithBulkActionAndAttributes::class), 'table'));
    $this->assertStringNotContainsString('row-selection', tag(componentHtml(PostsTable::class), 'table'));
});

test('an empty header or actions slot leaves no wrapper behind', function () {
    $html = componentHtml(PostsTableWithEmptySlots::class);

    $this->assertStringNotContainsString('empty-header-slot', $html);
    $this->assertStringNotContainsString('empty-actions-slot', $html);
});

test('a table with filters alone still shows them above it', function () {
    $this->assertStringContainsString('wire:model.live="dataTableStates.posts.filters.slug"', componentHtml(PostsTableWithFiltersOnly::class));
});

test('an actions slot alone still shows above the table', function () {
    $this->assertStringContainsString('<div class="ms-auto"><a href="/posts/create">New post</a></div>', componentHtml(PostsTableWithActionsSlotOnly::class));
});

test('the loading overlay follows the loading setting', function () {
    $this->assertStringContainsString('wire:loading.flex.delay.short', componentHtml(PostsTable::class));

    config(['datatable.loading' => false]);

    $this->assertStringNotContainsString('wire:loading.flex.delay.short', componentHtml(PostsTable::class));
});

test('the table is covered until it is ready only when it has column features and loading', function (?string $feature, bool $covered) {
    if ($feature !== null) {
        config(["datatable.{$feature}" => true]);
    }

    $html = componentHtml(PostsTable::class);

    $covered
        ? $this->assertStringContainsString('x-show="! ready"', $html)
        : $this->assertStringNotContainsString('x-show="! ready"', $html);

    config(['datatable.loading' => false]);

    $this->assertStringNotContainsString('x-show="! ready"', componentHtml(PostsTable::class));
})->with('columnFeatures');

dataset('columnFeatures', fn () => [
    'no column feature' => [null, false],
    'toggle' => ['toggleable_columns', true],
    'drag' => ['draggable_columns', true],
    'resize' => ['resizable_columns', true],
    'pin' => ['pinnable_columns', true],
]);

test('the overlay waits only for its own tables requests', function () {
    $named = componentHtml(PostsTable::class);
    $actions = Js::from(['sortDataTableBy', 'pageDataTableTo', 'resetDataTableState', 'runDataTableAction', 'runDataTableBulkAction']);

    $this->assertStringContainsString('wire:target="dataTableStates.posts.page,dataTableStates.posts.perPage"', $named);
    $this->assertStringContainsString("if (! {$actions}.includes(action.name) || action.params[0] !== 'posts') return", $named);
    $this->assertStringContainsString('wire:target="dataTableStates.page,dataTableStates.perPage"', componentHtml(FlatNamePostsTable::class));
});

test('the overlay shows the configured loading indicator', function () {
    config(['datatable.loading' => 'dots']);

    expect(substr_count(componentHtml(PostsTable::class), '<tk:loading variant="dots" />'))->toBe(2);
});

/**
 * The component as it renders, entities decoded and Livewire's morph markers dropped, so a pattern can follow
 * one tag to the next.
 */
function componentHtml(string $component): string
{
    return preg_replace('/<!--\[if (?:END)?BLOCK\]><!\[endif\]-->/', '', html_entity_decode(Livewire::test($component)->html(), ENT_QUOTES));
}

/**
 * The opening tag of the first <tk:$tag ...> as the stub renders it.
 */
function tag(string $html, string $tag): string
{
    // A tag ends at the first ">" outside quotes: a bound attribute may hold "=>".
    $pattern = '/<tk:'.preg_quote($tag, '/').'(?:\s(?:[^>"]|"[^"]*")*)?>/';

    expect($html)->toMatch($pattern);
    preg_match($pattern, $html, $match);

    return $match[0];
}

class PostsTableWithoutColumns extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()->for(Post::class);
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class PostsTableWithBulkActionAndAttributes extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->withAttribute('data-role', 'posts-grid')
            ->column(TextColumn::make('title'))
            ->bulkAction(BulkAction::delete()->call('deleteSelected'));
    }

    public function deleteSelected(Collection $records): void {}

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class PostsTableWithEmptySlots extends PostsTable
{
    public function render()
    {
        return <<<'BLADE'
            <div>
                <x-datatable :builder="$this->posts()">
                    <x-slot:header class="empty-header-slot"></x-slot:header>
                    <x-slot:actions class="empty-actions-slot"></x-slot:actions>
                </x-datatable>
            </div>
        BLADE;
    }
}

class PostsTableWithFiltersOnly extends PostsTable
{
    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->filter(SelectFilter::make('slug')->options(['a' => 'A']));
    }
}

class PostsTableWithActionsSlotOnly extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()->for(Post::class)->column(TextColumn::make('title'));
    }

    public function render()
    {
        return <<<'BLADE'
            <div>
                <x-datatable :builder="$this->posts()">
                    <x-slot:actions class="ms-auto"><a href="/posts/create">New post</a></x-slot:actions>
                </x-datatable>
            </div>
        BLADE;
    }
}

class PostsTableWithOwnXData extends PostsTable
{
    public function render()
    {
        return <<<'BLADE'
            <div><x-datatable :builder="$this->posts()" x-data="{ mine: 1 }" data-testid="posts-table" /></div>
        BLADE;
    }
}
