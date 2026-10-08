# Changelog

All notable changes to this package are documented in this file.

## [0.1.0] - 2026-10-08

First release.

### Tables

- `DataTableBuilder` declared as a method of a Livewire component (plain or `#[Computed]`, with a `DataTableBuilder` return type) and rendered with `<x-datatable>`; several tables per component, each with its own state.
- Built on the `tk:` components of [datalogix/tallkit](https://github.com/datalogix/tallkit) ^0.2; requires Laravel 12 or 13 and Livewire 4.
- State (sorts, page, per-page, search, filters) kept in the URL and, by default, in the session (`persist_state`); a "Clear filters" button puts it back to the table's defaults.
- Columns the user can show/hide, drag, resize and pin (`columnToggle()`, `columnDraggable()`, `columnResizable()`, `columnPinnable()`, per column too), remembered in the browser; `sticky()` columns.
- Row expansion built only for opened rows, row actions (inline or as a dropdown) and bulk actions with "select all matching", all checked server side with `authorize()` and a selection limit (`max_selection`).
- pt_BR translations.

### Columns

- `TextColumn`, `NumberColumn`, `DateColumn`, `BooleanColumn`, `BadgeColumn`, `ImageColumn`, `UserColumn`, `LinkColumn`, `IconColumn`, `ColorColumn`, `FileColumn`, `ProgressColumn`, `RatingColumn`, `RelationColumn`; `copyable()`, `formatUsing()`, `exportUsing()`.
- Dotted names read through relations (`author.name`, `tags.*.name`): eager loaded, searched and filtered with `whereHas`, sorted by a subquery that keeps the relation's own constraints.
- `NumberColumn` and `DateColumn` format for the app's locale; `number.*`/`date.*` config to override.

### Sorting, search and filters

- A header click sorts by that column alone (asc, desc, back to the default); shift-click adds it to a multiple sort, whose order shows on the headers. The primary key is always the last sort, so pages never overlap (`stableSort()`).
- Search across searchable columns with case-insensitive `LIKE` (`ILIKE` on Postgres, the `whereLike` macro when installed), full text, or Laravel Scout (`searchUsingScout()`, `scout_limit`).
- `InputFilter`, `SelectFilter` (only declared options get through), filterable columns, `like()`/`fullText()` modes; an unknown mode name throws.

### Export and import

- CSV (league/csv ^9.27) and XLSX (openspout ^4) export of the listed or selected rows, in the table's sort order and the user's column layout; the user picks columns, format and separator (`,` or `;`, Excel-friendly with a BOM). Large exports run in a queued job (`async()`), as the user who started them.
- Import with column mapping (guessed from headers, validated before it is queued), field rules and casts, `fillUsing()`, upserts limited to the records the table lists (by the primary key too, for an export → edit → import round trip), fast batched upserts, atomic imports, and a downloadable error report. Small files can be imported right away (`async()` on the import).
- Export/import definition classes (`ExportDefinition`, `ImportDefinition`), events when a job finishes, failure reasons shown in the modal, and `datatable:prune-files` scheduled hourly to delete files nobody downloaded.
- Exported values are guarded against spreadsheet formula injection; job ids are locked against the client.
