# Documentation

## Getting started

- [Introduction](getting-started/introduction.md): what the package does, its features and requirements
- [Installation](getting-started/installation.md): Composer, the Tailwind sources, the files you can publish and translations
- [A first table](getting-started/first-table.md): a complete component, and the rules that come from how the table talks to it
- [Recipes](getting-started/recipes.md): complete tables for common cases: a posts admin, a publishing queue, a large export, cells that save, a report with totals, two tables on one page

## Tables

- [Tables](tables/tables.md): rendering, slots and attributes, the query, building once per request, pagination and appearance (dense, striped, sticky header), empty tables, multiple and named tables, what the trait adds to your component
- [Rows and expansion](tables/rows.md): row attributes, clickable rows, row keys and a panel that opens under a row
- [State](tables/state.md): what a table remembers, the URL and the session, several components or instances on one page, sorts

## Columns

- [Columns](columns/columns.md): the options of every column, columns on relations, summaries, defaults for every column
- [Column types](columns/column-types.md): text, number, date, badge, image, user, relation and the other types, each with its own options
- [Editable cells](columns/editable-cells.md): switches, checkboxes, selects, fields and stars that save the row, with validation and authorization
- [Arranging columns](columns/arranging-columns.md): showing and hiding, reordering, resizing and pinning columns
- [Your own columns](columns/your-own-columns.md): a view for one column, a subclass, defaults for a class

## Filters and search

- [Filters](filters-and-search/filters.md): each filter type, filters from columns, custom queries, your own filters, clear filters
- [Search](filters-and-search/search.md): searchable columns, `searchUsing()`, Laravel Scout, `like`, exact and full-text matching, row order

## Actions

- [Row actions](actions/actions.md): what an action does (route, URL, component method, closure), ready-made actions, confirmations, visibility and permissions, inline or in a menu
- [Bulk actions](actions/bulk-actions.md): what the method receives, the selection limit, select all, export selected

## Export and import

- [Export](export-and-import/export.md): requirements, setup, permissions, definition classes, what an export writes, file formats, downloads, events
- [Import](export-and-import/import.md): import fields and mapping, relation columns, upserts, transactions, the error report, uploads
- [Queues](export-and-import/queues.md): background exports and imports, the worker, what the queue needs, cleaning up files

## Reference

- [Builder reference](reference/builder-reference.md): every method that configures a table, by subject, with a link to its guide
- [Configuration](reference/configuration.md): every key of `config/datatable.php`, its default and the method that overrides it per table
- [Testing](reference/testing.md): driving and checking your tables, their actions, cells, exports and imports in your own tests
- [Troubleshooting](reference/troubleshooting.md): what to check when a table shows up wrong or doesn't react, and what its error messages mean
- [Development](reference/development.md): working on the package itself: the tests, the browser tests, the linters and what the CI checks
