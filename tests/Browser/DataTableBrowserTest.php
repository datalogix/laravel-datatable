<?php

namespace Datalogix\DataTable\Tests\Browser;

use Datalogix\DataTable\Events\DataTableExportFinished;
use Datalogix\DataTable\Tests\Fixtures\BrowserLayoutPostsTable;
use Datalogix\DataTable\Tests\Fixtures\BrowserPostsTable;
use Datalogix\DataTable\Tests\Fixtures\BrowserUserColumnsTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use TALLKit\TALLKitServiceProvider;

/**
 * The table in a real browser (Pest's browser plugin, Playwright): what the other tests can't run, the table's
 * Alpine component (resources/js/datatable.js) against Livewire's and tallkit's own scripts.
 */
abstract class DataTableBrowserTestCase extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), TALLKitServiceProvider::class];
    }

    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('tallkit.icon.fetch', false);
    }

    protected function defineRoutes($router): void
    {
        $router->middleware('web')->get('/posts', fn () => view('fixtures::browser-page', ['component' => BrowserPostsTable::class]));
        $router->middleware('web')->get('/layout', fn () => view('fixtures::browser-page', ['component' => BrowserLayoutPostsTable::class]));
        $router->middleware('web')->get('/users', fn () => view('fixtures::browser-page', ['component' => BrowserUserColumnsTable::class]));
    }
}

uses(DataTableBrowserTestCase::class);

beforeEach(function () {
    // tallkit keeps the icons it resolves under storage/app/tallkit: on the fake disk, not testbench's storage.
    $this->app->useStoragePath(Storage::disk('local')->path('storage'));

    Post::create(['title' => 'Open']);
    Post::create(['title' => 'Guarded']);
    Post::create(['title' => 'Third']);
});

test('the table starts its alpine component and saves an edited cell', function () {
    $page = visit('/posts');

    browserWaitFor($page, "Alpine.\$data(document.querySelector('[x-data^=\"datalogixDataTable\"]')).key === 'posts'");

    $page->click('[data-datatable-cell="dataTableCells.posts.is_admin.1"] input[type=checkbox]');
    browserWaitUntil($page, fn () => (bool) Post::find(1)->is_admin);

    $page->assertChecked('[data-datatable-cell="dataTableCells.posts.is_admin.1"] input[type=checkbox]');
    $page->assertNoJavaScriptErrors();
});

test('a refused edit puts the switch back and says why', function () {
    $page = visit('/posts');
    $switch = '[data-datatable-cell="dataTableCells.posts.is_admin.2"] input[type=checkbox]';

    $page->click($switch);
    browserWaitFor($page, "document.body.innerText.includes('You may not make this change.')");

    $page->assertNotChecked($switch);
    expect((bool) Post::find(2)->is_admin)->toBeFalse();
    $page->assertNoJavaScriptErrors();
});

test('a fixed confirm asks without the server and runs on the selection', function () {
    $page = visit('/posts');
    browserSelect($page, [1, 2]);

    browserClickButton($page, 'Archive');
    browserWaitFor($page, "document.body.innerText.includes('Archive the selected posts?')");
    browserClickButton($page, 'Confirm');
    browserWaitFor($page, browserSelectedCount().' === 0');

    expect(Post::where('slug', 'archived')->pluck('id')->all())->toBe([1, 2]);
    $page->assertNoJavaScriptErrors();
});

test('a confirm the server writes from the selection runs on that selection', function () {
    $page = visit('/posts');
    browserSelect($page, [1, 3]);

    // The server forgets the selection after answering: the table's own must survive it.
    browserClickButton($page, 'Flag');
    browserWaitFor($page, "document.body.innerText.includes('Flag 2 posts?')");

    expect($page->script(browserSelectedCount()))->toBe(2);

    browserClickButton($page, 'Confirm');
    browserWaitFor($page, browserSelectedCount().' === 0');

    expect(Post::where('slug', 'flagged')->pluck('id')->all())->toBe([1, 3]);
    $page->assertNoJavaScriptErrors();
});

test('a bulk action that keeps the selection leaves it on screen', function () {
    $page = visit('/posts');
    browserSelect($page, [2]);

    browserClickButton($page, 'Touch');
    browserWaitUntil($page, fn () => Post::find(2)->slug === 'touched');

    expect($page->script(browserSelectedCount()))->toBe(1);
    $page->assertNoJavaScriptErrors();
});

test('export selected opens the export modal for the selection', function () {
    $page = visit('/posts');
    browserSelect($page, [3]);

    browserClickButton($page, 'Export selected');
    browserWaitFor($page, "document.body.innerText.includes('Only the 1 selected row is exported.')");

    expect($page->script('Livewire.first().dataTableExportRecordKeys'))->toBe(['3'])
        ->and($page->script(browserSelectedCount()))->toBe(1);
    $page->assertNoJavaScriptErrors();
});

test('a column dragged by its handle changes place and keeps it after a reload', function () {
    $page = visit('/layout');
    browserTableReady($page);

    expect($page->script(browserHeaders()))->toBe(['id', 'title', 'slug']);

    $page->drag('th[data-tallkit-column-key="slug"] [x-sort\:handle]', 'th[data-tallkit-column-key="id"]');
    browserWaitFor($page, browserHeaders().".join() === 'slug,id,title'");

    $page->refresh();
    browserTableReady($page);
    browserWaitFor($page, browserHeaders().".join() === 'slug,id,title'");
    $page->assertNoJavaScriptErrors();
});

test('a column dragged by its edge changes width and keeps it after a reload', function () {
    $page = visit('/layout');
    browserTableReady($page);
    $width = "document.querySelector('th[data-tallkit-column-key=\"id\"]').getBoundingClientRect().width";
    $before = $page->script($width);

    $page->drag('th[data-tallkit-column-key="id"] [role=separator]', 'th[data-tallkit-column-key="title"]');
    browserWaitFor($page, "{$width} > {$before} + 20");
    $after = $page->script($width);

    $page->refresh();
    browserTableReady($page);
    browserWaitFor($page, "Math.abs({$width} - {$after}) < 2");
    $page->assertNoJavaScriptErrors();
});

test('an export downloads the file with the columns as the user sees them', function () {
    $csv = null;
    $path = null;
    Event::listen(function (DataTableExportFinished $event) use (&$csv, &$path) {
        $path = $event->path;
        $csv = Storage::disk($event->disk)->get($path);
    });

    $page = visit('/layout');
    browserTableReady($page);
    $page->drag('th[data-tallkit-column-key="slug"] [x-sort\:handle]', 'th[data-tallkit-column-key="id"]');
    browserWaitFor($page, browserHeaders().".join() === 'slug,id,title'");

    $page->script(browserTable().'.openExport()');
    browserClickButton($page, 'Export');

    // Deleted once it is sent: the browser did go and get it.
    browserWaitUntil($page, function () use (&$path) {
        return $path !== null && ! Storage::disk('local')->exists($path);
    });

    expect(explode("\n", trim($csv, "\u{FEFF}\n")))->toBe(['Slug,Id,Title', ',1,Open', ',2,Guarded', ',3,Third']);
    $page->assertNoJavaScriptErrors();
});

test('an import uploads a file, maps its columns and saves the rows', function () {
    // Where Livewire keeps an upload while tests run.
    Storage::fake('tmp-for-tests');
    Storage::disk('local')->put('import.csv', "title,slug\nFourth,fourth\nFifth,fifth\n");

    $page = visit('/layout');
    browserTableReady($page);
    $page->script(browserTable().'.openImport()');

    browserWaitFor($page, "document.body.innerText.includes('Send a file to start the import.')");
    $page->attach('input[type=file]', Storage::disk('local')->path('import.csv'));
    browserClickButton($page, 'Next: map columns');
    browserClickButton($page, 'Run import');
    browserWaitFor($page, "document.body.innerText.includes('2 created, 0 updated, 0 with errors.')");

    expect(Post::where('id', '>', 3)->pluck('slug', 'title')->all())->toBe(['Fourth' => 'fourth', 'Fifth' => 'fifth']);
    $page->assertNoJavaScriptErrors();
});

test('the filters panel opens, stays open while filtering and counts the active filters', function () {
    Post::find(2)->update(['slug' => 'guarded']);
    $page = visit('/layout');
    browserTableReady($page);
    $panel = "document.querySelector('[x-show=filtersOpen]')";

    expect($page->script("{$panel}.offsetParent === null"))->toBeTrue();

    browserClickButton($page, 'Filters');
    browserWaitFor($page, "{$panel}.offsetParent !== null && document.querySelector('[aria-expanded=true][aria-controls=\"' + {$panel}.id + '\"]')");

    $page->type('[x-show=filtersOpen] input', 'guarded');
    browserWaitFor($page, "document.body.innerText.includes('Filters (1)') && ! document.body.innerText.includes('Third') && ! document.body.innerText.includes('Open')");

    expect($page->script("{$panel}.offsetParent !== null"))->toBeTrue();
    $page->assertNoJavaScriptErrors();
});

test('a simple pagination goes forward and back, and its page size goes back to the first page', function () {
    $page = visit('/layout');
    browserTableReady($page);
    $ids = "[...document.querySelectorAll('tbody tr td:first-child')].map((td) => td.innerText.trim()).join()";
    $button = fn (string $step) => "document.querySelector('nav button[wire\\\\:click*=\"pageDataTableTo\"]:".($step === 'next' ? 'last' : 'first')."-of-type')";

    browserWaitFor($page, "{$ids} === '1,2' && document.body.innerText.includes('Page 1')");
    $page->script($button('next').'.click()');
    browserWaitFor($page, "{$ids} === '3' && document.body.innerText.includes('Page 2') && ".$button('next').'.disabled');
    $page->script($button('previous').'.click()');
    browserWaitFor($page, "{$ids} === '1,2'");
    $page->script($button('next').'.click()');
    browserWaitFor($page, "{$ids} === '3'");
    $page->select('select[aria-label="Items per page"]', '5');
    browserWaitFor($page, "{$ids} === '1,2,3' && document.body.innerText.includes('Page 1')");
    $page->assertNoJavaScriptErrors();
});

test('a user column in logo mode shows the avatar image whole, one without crops it', function () {
    $page = visit('/users');
    $image = fn (string $column) => "document.querySelector('tbody tr[data-id=\"1\"] td[data-tallkit-column-key=\"{$column}\"] img')";

    // Still there once decoded: tallkit removes an image that fails to load.
    browserWaitFor($page, $image('title').'?.complete && '.$image('title').'.naturalWidth > 0 && '.$image('slug').'?.complete && '.$image('slug').'.naturalWidth > 0');

    expect($page->script($image('title').'.classList.contains(\'object-contain\')'))->toBeTrue()
        ->and($page->script($image('title').'.classList.contains(\'object-cover\')'))->toBeFalse()
        ->and($page->script($image('slug').'.classList.contains(\'object-cover\')'))->toBeTrue()
        ->and($page->script($image('slug').'.classList.contains(\'object-contain\')'))->toBeFalse();
    $page->assertNoJavaScriptErrors();
});

/**
 * Waits up to 5 seconds for a JavaScript condition to hold in the page.
 */
function browserWaitFor(mixed $page, string $condition): void
{
    $quoted = json_encode($condition);

    $page->script(<<<JS
        new Promise((resolve, reject) => {
            const start = Date.now()
            const tick = () => {
                let ok = false
                try { ok = !! ({$condition}) } catch (e) {}
                if (ok) resolve(true)
                else if (Date.now() - start > 5000) reject(new Error('Timed out waiting for: ' + {$quoted}))
                else setTimeout(tick, 50)
            }
            tick()
        })
    JS);
}

/**
 * Waits up to 5 seconds for $condition to hold on the server side (the database). The page's requests are answered
 * by this very process, only while the plugin waits: a plain sleep() would hold them back.
 */
function browserWaitUntil(mixed $page, \Closure $condition): void
{
    $start = microtime(true);

    while (! $condition()) {
        if (microtime(true) - $start > 5) {
            test()->fail('Timed out waiting on the server side.');
        }

        $page->wait(0.1);
    }
}

/**
 * Checks the rows' selection boxes, once the table can select.
 *
 * @param  list<int>  $ids
 */
function browserSelect(mixed $page, array $ids): void
{
    browserWaitFor($page, "document.querySelector('[data-tallkit-table-container]') && Alpine.\$data(document.querySelector('[data-tallkit-table-container]')).selectedIds !== undefined");

    foreach ($ids as $id) {
        $page->click("tbody tr[data-id=\"{$id}\"] [data-role=row-selection]");
    }

    browserWaitFor($page, browserSelectedCount().' === '.count($ids));
}

/**
 * Clicks the visible button labelled $label (in the bulk bar or an open modal), once it is enabled.
 */
function browserClickButton(mixed $page, string $label): void
{
    $label = json_encode($label);

    browserWaitFor($page, "[...document.querySelectorAll('button')].some((b) => b.offsetParent !== null && ! b.disabled && b.textContent.trim() === {$label})");

    $page->script("[...document.querySelectorAll('button')].filter((b) => b.offsetParent !== null && b.textContent.trim() === {$label}).at(-1).click()");
}

/**
 * The expression giving how many rows the table has selected.
 */
function browserSelectedCount(): string
{
    return "Alpine.\$data(document.querySelector('[data-tallkit-table-container]')).selectedIds.length";
}

/**
 * Waits until the table's columns can be arranged.
 */
function browserTableReady(mixed $page): void
{
    browserWaitFor($page, browserTable().'.ready && '.browserTable().'.table');
}

/**
 * The expression giving the table's own Alpine component (resources/js/datatable.js).
 */
function browserTable(): string
{
    return "Alpine.\$data(document.querySelector('[x-data^=\"datalogixDataTable\"]'))";
}

/**
 * The expression giving the names of the columns, in the order of their headers on screen.
 */
function browserHeaders(): string
{
    return "[...document.querySelectorAll('th[data-tallkit-column-key]')].map((th) => th.dataset.tallkitColumnKey)";
}
