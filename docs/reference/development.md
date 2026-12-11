# Development

Working on the package itself: installing it from a clone, running the tests and the linters, and what the CI checks.

## Setting up

Clone the repository and install the PHP and the Node dependencies. Node brings Prettier (with the plugins Pint uses for the Blade views) and Playwright, for the browser tests.

```bash
git clone https://github.com/datalogix/laravel-datatable.git
cd laravel-datatable
composer install && npm ci
```

## Tests

```bash
composer test                # the whole suite (Pest), without the browser tests
vendor/bin/pest --filter 'some test description'
vendor/bin/pest tests/Feature/DataTableSortTest.php
vendor/bin/pest --coverage   # with coverage: needs Xdebug or PCOV
```

The tests run on [Orchestra Testbench](https://github.com/orchestral/testbench) with SQLite in memory: no database to set up.

The browser tests run the table's JavaScript in Chromium, through Pest's browser plugin and Playwright. Install Chromium once:

```bash
npx playwright install chromium
composer test:browser
```

The plugin needs PHP 8.4, while the package supports 8.2: `composer test:browser` installs it on a copy of `composer.json`, and a later `composer install` removes it.

## Code style and static analysis

```bash
composer lint     # checks only: Pint (PHP and Blade), Prettier (resources/js), PHPStan and Rector
composer format   # fixes: Rector, then Pint and Prettier
```

## Continuous integration

Every pull request and every push to `main` runs:

- the tests on PHP 8.2 to 8.5, Laravel 12 and 13, with the lowest and the newest versions of the dependencies;
- Pint, PHPStan and Rector, on the newest PHP;
- a coverage check: every line of `src/` has to be reached by a test, so a new branch needs a test of its own;
- the browser tests, once, on the newest combination.

## Documentation

The guides are the Markdown files of `docs/`, which the [docs site](https://laravel-datatable.datalogix.com.br/) renders as they are, `docs/README.md` being its menu. A ` ```php live ` block runs on the site as a table on sample posts, above its code. `tests/Unit/DocsLinksTest.php` checks that every link between the docs reaches a page and a heading.
