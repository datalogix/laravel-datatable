<?php

namespace Datalogix\DataTable\Tests\Browser;

use Datalogix\DataTable\Tests\Fixtures\BrowserPostsTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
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
 * Clicks the visible button labelled $label (in the bulk bar or an open modal).
 */
function browserClickButton(mixed $page, string $label): void
{
    $label = json_encode($label);

    browserWaitFor($page, "[...document.querySelectorAll('button')].some((b) => b.offsetParent !== null && b.textContent.trim() === {$label})");

    $page->script("[...document.querySelectorAll('button')].filter((b) => b.offsetParent !== null && b.textContent.trim() === {$label}).at(-1).click()");
}

/**
 * The expression giving how many rows the table has selected.
 */
function browserSelectedCount(): string
{
    return "Alpine.\$data(document.querySelector('[data-tallkit-table-container]')).selectedIds.length";
}
