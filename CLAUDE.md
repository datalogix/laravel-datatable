# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Commands

```bash
composer test                     # full suite, no coverage (vendor/bin/phpunit --no-coverage)
composer test:coverage            # needs Xdebug
npm ci                            # Prettier + plugins, needed by Pint --blade
composer format                   # Laravel Pint, PHP and Blade views (fixes formatting)
composer lint                     # Pint --test --blade, then PHPStan (Larastan, level 5)
vendor/bin/phpunit --no-coverage --filter test_some_name
vendor/bin/phpunit --no-coverage tests/Feature/DataTableSortTest.php
```

CI (`.github/workflows/datalogix.yml`) runs the shared `datalogix/workflows` package pipeline (`package.yml@v2`) on pushes to `main` and on pull requests, with `test-command: vendor/bin/phpunit` so the coverage job gets its Clover report and a 100% minimum coverage; `phpunit.xml.dist` writes `clover.xml` for Codecov.

Test methods use the `test_` prefix, never the `#[Test]` attribute.

## What this is

A Laravel 12/13 + Livewire ^4.4.8 package (`Datalogix\DataTable\`) for server-driven tables: columns, search, filters, sorts, pagination, row/bulk actions, row expansion, summaries, CSV/XLSX export and import. The views are built from the `tk:` Blade components of `datalogix/tallkit` (^0.2), which also owns the client-side column drag/resize/pin/visibility behaviour.

`league/csv`, `openspout/openspout`, `laravel/scout` and `ext-intl` are optional: code reaching them goes through `Support/OptionalDependency` and the reader/writer factories, which fail with a clear message when the package is missing.

## Architecture

**Builder, declared as a component method.** A Livewire component uses `Livewire\Concerns\InteractsWithDataTable` and defines a public method returning `DataTableBuilder` (optionally `#[Computed]`). The view renders `<x-datatable :builder="$this->table()" />`. The builder is rebuilt on every request (once to handle an action, again to render), so it is pure configuration — never store state on it.

- `DataTableBuilder` is composed of `src/Concerns/InteractsWith*` traits (columns, filters, sort, export, import...). Its `key` is the method name (found via `debug_backtrace` in `resolveCallingFunction()`); `name` defaults to the key and can't contain a dot or be one of `RESERVED_NAMES`.
- The browser calls back with that key. `Support/DataTableBuilderResolver` only invokes public, non-static methods without required parameters whose declared return type is a non-nullable `DataTableBuilder` — this is a security boundary, keep it.
- `src/Livewire/Concerns/InteractsWithDataTable*` are the component-side traits: public Livewire actions (sort, search, page, runDataTableAction, export, import...) that resolve the builder by key and act on it.

**State.** Each table's state (`sorts`, `page`, `perPage`, `search`, `filters`) lives in the component's `dataTableStates` array (`dataTableStates.<name>.<field>`; the name defaults to the method key; only a table made with `name: ''` sits at the root). `DataTableState` is the immutable, normalized value read from it. `updatedDataTableStates()` in `InteractsWithDataTableState` routes every kind of Livewire update back through per-field sync methods. State is also bound to the query string and, by default (`persist_state`), the session (`Concerns/InteractsWithSessionPersistence`, key scoped by component and table).

**Rendering.** `View/Components/DataTable` (`<x-datatable>`) requires being rendered inside a Livewire component using the trait; it asks the component for the state and rows and renders `resources/views/datatable.blade.php`, which composes the other partials (`columns/`, `filters/`, `export/`, `import/`...). Column and filter classes in `src/Columns` / `src/Filters` pick their view in `defaultView()`: by default the one named after the package class they are or extend (`columns/badge`...); text, number and date columns have none (escaped text), and both range filters share `filters/range`.

**Export / import jobs.** `ExportDataTableJob` / `ImportDataTableJob` can't serialize the component, so they carry the component name, the table key and a `MountStateSnapshot`, then rebuild the component with `Livewire::new()`, replay mount state and resolve the builder again — anything a builder depends on must be reproducible that way. Jobs run under the starting user (`Support/AuthContext`). Progress/cancel state is per export/import type and per table in `Support/DataTableStatusStore` (cache). Finished files are served through the signed, owner-bound `datatable.download` route (`Http/DataTableDownloadController`, `Export/ExportFile`); `datatable:prune-files` (scheduled hourly) removes old ones. `exportable()` / `importable()` accept a closure or an `ExportDefinition` / `ImportDefinition` class.

Import safety invariants: `Import/ColumnMapping` only maps to allowlisted import fields (relation columns are never import fields), and writes go through `fillUsing` / the configured `UpsertStrategy`.

## Tests

- Base class `tests/TestCase.php` (graham-campbell/testbench) creates a `posts` table; `tests/Support/FixturesServiceProvider` (in `getPackageProviders()`) registers the `fixtures::` view namespace (`tests/Fixtures`, which holds the sample Livewire components). `testbench.yaml` lists it with the package provider so Larastan sees `datatable::` and `fixtures::` views.
- tallkit is in `vendor/`, but tests don't register its service provider: `tk:` tags render as inert literal markup and `TALLKit` is aliased to `Tests\Support\TallKitFacadeStub` (keep it in sync with the real facade's API). Tests that need evaluated `tk:` attributes use the `RendersTallKitStubs` trait, which clears compiled views before and after. Attributes merged by tallkit closures can't be observed in PHPUnit at all — those need a browser check in a real app.
- `tests/Support/*_override.php` (autoloaded files) shadow `debug_backtrace`, `class_exists` and `register_shutdown_function` inside the package namespaces, toggled by `OverrideFlags` to reach otherwise-unreachable branches. Reset any flag you set in a `finally`.
- `TestCase::withQueryGrammar()` compiles SQL for another driver (Postgres, MySQL, SQL Server) without that database.

## Conventions

- Config lives in `config/datatable.php`; builder defaults are read from it in `DataTableBuilder::__construct()`.
- User-facing strings go through `__()` and need a matching entry in `resources/lang/pt_BR.json`.
- Classes used in views and in `src/` must be literal Tailwind class strings (apps add both paths as Tailwind `@source`); generated class names won't be picked up.
- Never put a Blade directive (`@if`...) inside a `<tk:...>` tag: tallkit's compiler can't take it (`ViewsCompileWithTallKitTest` catches it). Bind the attribute instead (`:target="$x"`), null leaves it out.
- Record user-visible behaviour or config-shape changes in `CHANGELOG.md`.
- User docs: `README.md` keeps requirements, installation and a first table; the reference lives in `docs/` (one file per subject, `docs/README.md` is the index). `resources/boost/guidelines/core.blade.php` is the Laravel Boost guide shipped to apps. Update them with the public API.
- Issues and pull requests: English
