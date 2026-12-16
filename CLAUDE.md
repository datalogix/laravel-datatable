# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Commands

```bash
npm ci                            # Prettier + plugins (Pint --blade, resources/js) and Playwright (composer test:browser)
composer test                     # full suite (vendor/bin/pest --parallel), without tests/Browser
composer test:browser             # tests/Browser in Chromium; once: npx playwright install chromium
composer format                   # Rector, then Laravel Pint on PHP and Blade views, then Prettier on resources/js (applies fixes)
composer lint                     # Pint --test --blade, Prettier --check on resources/js, PHPStan (Larastan, level 6, with `phpstan-baseline.neon`), then Rector --dry-run
vendor/bin/pest --filter 'some test description'
vendor/bin/pest tests/Feature/DataTableSortTest.php
vendor/bin/pest --coverage        # needs Xdebug or PCOV
```

CI (`.github/workflows/datalogix.yml`) runs the shared `datalogix/workflows` package pipeline (`package.yml@v2`) on pushes to `main` and on pull requests (not on drafts, `drafts: false`: they run once marked ready), with its defaults: `composer test` (so Pest) on PHP 8.2-8.5 × Laravel 12/13 × prefer-lowest/prefer-stable, then once on the highest PHP: Pint, PHPStan, Rector (dry-run) and a 100% minimum coverage. Its `claude` job (`package-claude.yml@v2`, needs the `CLAUDE_CODE_OAUTH_TOKEN` secret) adds Claude's code review and security review to pull requests. The matrix installs both openspout 4.x (prefer-lowest) and 5.x, while PHPStan only sees 5.x. `phpunit.xml.dist` writes `clover.xml` for that check and Codecov. Any new branch therefore needs a test that reaches it. The pipeline's `browser` job (part of its required `all-checks`) runs `composer test:browser` once, on the newest combination, after installing Playwright's Chromium because `package.json` requires `playwright`.

## What this is

A Laravel 12/13 + Livewire ^4.4.8 package (`Datalogix\DataTable\`) for server-driven tables: columns, search, filters, sorts, pagination, row/bulk actions, row expansion, summaries, CSV/XLSX export and import. The views are built from the `tk:` Blade components of `datalogix/tallkit` (1.x), which also owns the client-side column drag/resize/pin/visibility behaviour.

`league/csv`, `openspout/openspout`, `laravel/scout` and `ext-intl` are optional: code reaching them goes through `Support/OptionalDependency` and the reader/writer factories, which fail with a clear message when the package is missing.

## Layout

- `src/DataTableBuilder.php`: the table definition, composed of the `src/Concerns/InteractsWith*` traits (columns, filters, search, sort, pagination, actions, summaries, export, import, session persistence...).
- `src/DataTableState.php`: immutable, normalized state of one table.
- `src/Livewire/Concerns/InteractsWithDataTable*.php`: the traits the app's Livewire component uses.
- `src/Columns`, `src/Filters`, `src/Actions`: the column, filter and action classes apps instantiate. `Columns/EditableColumn` is the base of the columns that save from the table (Toggle, Checkbox, Select, Input, Rating with `editable()`); `Concerns/InteractsWithOptions` holds the select options (and `searchableOptions()`, the combobox) shared by `SelectFilter` and `SelectColumn`.
- `src/Export`, `src/Import` (with `Writers/`, `Readers/`), `src/Jobs`, `src/Events`, `src/Exceptions`: export/import pipeline.
- `src/Http/DataTableDownloadController.php`, `src/Console/Commands/PruneDataTableFiles.php`: download route and file cleanup.
- `src/View/Components/DataTable.php` + `resources/views/`: rendering. `resources/lang/pt_BR.json`: translations. `config/datatable.php`: config.
- `src/Support`: internals (builder resolver, status store, auth context, CSV dialect, relation paths, safe URLs...).

## Architecture

**Builder, declared as a component method.** A Livewire component uses `src/Livewire/Concerns/InteractsWithDataTable.php` and defines a public method returning `DataTableBuilder` (optionally `#[Computed]`). The view renders `<x-datatable :builder="$this->table()" />`. The builder is rebuilt on every request (once to handle an action, again to render), so it is pure configuration — never store state on it.

- The builder's `key` is the method name (found via `debug_backtrace` in `resolveCallingFunction()`); `name` defaults to the key and can't contain a dot or be one of `RESERVED_NAMES`.
- The browser calls back with that key. `Support/DataTableBuilderResolver` only invokes public, non-static methods without required parameters whose declared return type is a non-nullable `DataTableBuilder` — this is a security boundary, keep it.
- The component-side traits expose public Livewire actions (sort, search, page, runDataTableAction, export, import...) that resolve the builder by key and act on it. Anything public on them is reachable from the browser.

**State.** Each table's state (`sorts`, `page`, `perPage`, `search`, `filters`) lives in the component's `dataTableStates` array (`dataTableStates.<name>.<field>`; the name defaults to the method key; only a table made with `name: ''` sits at the root). `DataTableState` is the value read from it. `updatedDataTableStates()` in `InteractsWithDataTableState` routes every kind of Livewire update back through per-field sync methods. State is also bound to the query string and, by default (`persist_state`), the session (`Concerns/InteractsWithSessionPersistence`, key scoped by component and table).

**Rendering.** `<x-datatable>` must be rendered inside a Livewire component using the trait; it asks the component for the state and rows and renders `resources/views/datatable.blade.php`, which composes the other partials (`columns/`, `filters/`, `export/`, `import/`...). Column and filter classes pick their view in `defaultView()`: by default the one named after the package class they are or extend (`columns/badge`...); text, number and date columns have none (escaped text), and `NumberRangeFilter` uses `filters/range` and `DateRangeFilter` `filters/date-range` (tallkit's date picker).

**Export / import jobs.** `ExportDataTableJob` / `ImportDataTableJob` can't serialize the component, so they carry the component name, the table key and a `MountStateSnapshot`, then rebuild the component with `Livewire::new()`, replay mount state and resolve the builder again — anything a builder depends on must be reproducible that way. Jobs run under the starting user (`Support/AuthContext`). Progress/cancel state is per export/import type and per table in `Support/DataTableStatusStore` (cache). Finished files are served through the signed, owner-bound `datatable.download` route (`Http/DataTableDownloadController`, `Export/ExportFile`); `datatable:prune-files` (scheduled hourly) removes old ones. `exportable()` / `importable()` accept a closure or an `ExportDefinition` / `ImportDefinition` class.

**Editable cell invariants.** `updateDataTableCell()` finds the row through `resolveRecord()` (the table's own scoped query, 404 otherwise), checks `isEditable()` (403), then refuses, into the error bag under the cell's `getCellKey()` plus a `datatable-cell-refused` browser event that puts the field back, anything `acceptedValue()`, `rules()` or `isAuthorized()` doesn't let through, before `update()` and the `DataTableCellUpdated` event. Keep every check: like the actions, it is reachable from the browser with any arguments.

**API naming.** Setters have no prefix (`label()`, `color()`), getters are `get*()`, booleans `is*()`/`has*()`/`should*()`; HTML attributes only through `attributes()`/`withAttribute()` (no magic methods). Methods only the package's views and traits call are marked `@internal`.

**Import safety invariants.** `Import/ColumnMapping` only maps to allowlisted import fields (relation columns are never import fields), and writes go through `fillUsing` / the configured `UpsertStrategy`.

## Tests

- Tests use Pest's function syntax: `test('does something', function () { ... })`, with `expect()` or `$this->assert*()`. Each file declares its base with `uses(TestCase::class, ...)` (there is no `tests/Pest.php`): the 19 unit files that need no Laravel app use none, and the five that change the app's providers or config before it boots (download route, icon names, tallkit views, browser) declare a small `abstract class ...TestCase extends TestCase` of their own.
- Each test file keeps its namespace (`Datalogix\DataTable\Tests\Feature`...), so its helper functions are namespaced: two files of one folder can't both declare `builder()`, hence names like `exporterBuilder()`. A helper that needs the running test uses `test()` (`test()->actingAs(...)`, `test()->target->files`). A builder's key comes from the calling method's name, so a test that needs a derived key calls a method of a class, not a function or a closure.
- `tests/Unit` covers single classes (columns, filters, support classes); `tests/Feature` covers a table rendered and driven through Livewire.
- `tests/Browser` runs `resources/js/datatable.js` for real (Pest's browser plugin, Playwright, with tallkit's provider and a full page, `fixtures::browser-page`): what the other tests can't observe, such as Livewire emptying an array it was handed. It is a phpunit suite of its own, out of `composer test` and coverage. The plugin needs PHP 8.4 while the package supports 8.2, so it stays out of `composer.json`: `tests/Browser/install-plugin.php` (run by `composer test:browser`) installs it through a copy of composer.json, and a later `composer install` removes it. The app answers the page's requests from the test's own process, only while the plugin waits: wait on the page with `browserWaitFor()` (a JavaScript condition) or on the database with `browserWaitUntil()` (it calls `$page->wait()`), never `sleep()`.
- Base class `tests/TestCase.php` (orchestra/testbench, in-memory SQLite) creates a `posts` table; `tests/Support/FixturesServiceProvider` (in `getPackageProviders()`) registers the `fixtures::` view namespace (`tests/Fixtures`, which holds the sample Livewire components). `testbench.yaml` lists it with the package provider so Larastan sees `datatable::` and `fixtures::` views.
- tallkit is in `vendor/`, but tests don't register its service provider: `tk:` tags render as inert literal markup and `TestCase` binds tallkit's real `TALLKit` class and facade by hand. Tests that need evaluated `tk:` attributes use the `RendersTallKitStubs` trait, which clears compiled views before and after. Attributes merged by tallkit closures can't be observed in the tests at all — those need a browser check in a real app.
- `tests/Support/*_override.php` (autoloaded files) shadow `debug_backtrace`, `class_exists`, `register_shutdown_function` and `connection_aborted` inside the package namespaces, toggled by `OverrideFlags` to reach otherwise-unreachable branches. Reset any flag you set in a `finally`.
- `TestCase::withQueryGrammar()` compiles SQL for another driver (Postgres, MySQL, SQL Server) without that database.

## Conventions

- Config lives in `config/datatable.php`; builder defaults are read from it in `DataTableBuilder::__construct()`.
- User-facing strings go through `__()` and need a matching entry in `resources/lang/pt_BR.json`.
- Classes used in views and in `src/` must be literal Tailwind class strings (apps add both paths as Tailwind `@source`); generated class names won't be picked up.
- A `tk:` component that keeps its own state (combobox, `wire:ignore`) isn't morphed: key it by the value it shows to get a fresh one. Its `picked` event doesn't bubble and lands on its hidden field, which gets the tag's attributes, so bind `x-on:picked` on the tag. Style its parts through prefixed attributes (`combobox:class`, `popover:class`, `selected-clear:class`): a bare `class` changes how the control is drawn.
- The views' JavaScript lives in `resources/js/datatable.js`, the `datalogixDataTable` Alpine component on the table's root (`x-data="datalogixDataTable({ key, modals, columnFilterModels })"` in `datatable.blade.php`). `Support/DataTableScript::tag()` puts it in the page inline through Livewire's `@assets` (once per page, also in an update that renders the first table, `inject_assets` off included), with the app's `Vite::cspNonce()` when there is one: plain JS, nothing for apps to build or publish. It holds the methods the views call (`runBulkAction()`, `openExport()`, `openImport()`, `callAndClose()`, `cellRefused()`); views call them rather than build `$wire` chains in PHP, and an editable cell is plain HTML marked `data-datatable-cell`, with no Alpine of its own. Tests check the script through `DataTableScript::contents()` and what a table hands it through `TestCase::dataTableConfig()`.
- Give `$wire.$set()` a copy of an Alpine array (`[...selectedIds]`): Livewire keeps the array it gets and empties it in place when the server resets the property, which empties the table's selection with it.
- Never put a Blade directive (`@if`...) inside a `<tk:...>` tag: tallkit's compiler can't take it (`ViewsCompileWithTallKitTest` catches it). Bind the attribute instead (`:target="$x"`), null leaves it out.
- User docs live in `docs/`, which the Datalogix docs site renders as they are (same pattern as tallkit): one file per subject, in the subfolder of its menu group (`getting-started/`, `tables/`, `columns/`, `filters-and-search/`, `actions/`, `export-and-import/`, `reference/`), and `docs/README.md` at the root is the index and the site's menu. The site finds a doc by its file name (`/docs/column-types`), so names stay unique and one folder down at most. Each file starts with `# Title` and a one-sentence intro (the site's summary) before its first `##`; links between docs are relative to the linking file (`editable-cells.md#validation-and-authorization` in its folder, `../tables/state.md` from another), never to the root README; `tests/Unit/DocsLinksTest.php` checks links, anchors, the index and the unique names. A ` ```php live ` block (the `use` lines and the methods of a Livewire component: a `table(): DataTableBuilder` and what its actions call, on `App\Models\Post` with `title`, `status` draft/published/archived, `rating` 1-5, `views`, `featured`, `published_at`, an `author` user, and for the column types `color` (hex), `country` (ISO code), `cover` (an image URL), `attachment` (a file path), `payload` (array: `words`, `minutes`, `tags`), `shortcut` (`mod.k`...) and `snippet` (a line of code)) runs on the site above its code (` ```php live collapsed ` folds the code behind an "Expand" button, as the column types do): keep it to those fields, at most 4 columns (wider scrolls), and check it runs. `README.md` stays short: badges, one line, `composer require`, a small example, the requirements, a link to the docs and License; working on the package (tests, linters, CI) is `docs/reference/development.md`, not the README. `resources/boost/guidelines/core.blade.php` is the Laravel Boost guide shipped to apps, all of it inside one `@verbatim`: Blade compiles a `<x-slot:...>` or `<x-...>` tag even in Markdown backticks, which breaks the guide. Update them with the public API.
- Issues and pull requests: English.
- Commits: Conventional Commits
