# Installation

The package, the Tailwind sources its views need, and the files you can publish.

## Package

Install the package with Composer:

```bash
composer require datalogix/laravel-datatable
```

The service provider is registered automatically by Laravel package discovery. Composer also installs [tallkit](https://github.com/datalogix/tallkit), the Blade components the table is drawn with.

For CSV and XLSX export and import, also install `league/csv` and/or `openspout/openspout` (see the [requirements](introduction.md#requirements)):

```bash
composer require league/csv openspout/openspout
```

## Styles and scripts

The table's views are styled with Tailwind CSS classes, through tallkit's components. Two things are needed for them to show right.

First, include tallkit's assets in your app as [its installation guide](https://github.com/datalogix/tallkit/blob/main/docs/guides/installation.md) describes.

Then let your Tailwind build see the classes this package's views and columns use: tallkit's stylesheet only scans tallkit's own views. Add these paths to your CSS entry (`resources/css/app.css`; the paths are relative to it), next to tallkit's:

```css
@source '../../vendor/datalogix/laravel-datatable/resources/views';
@source '../../vendor/datalogix/laravel-datatable/src';
```

Classes you pass yourself (`IconColumn::classes()`, `BooleanColumn::classes()`, `ImageColumn::classes()`, `->withAttribute('class', ...)`) must be written out in full in a file your Tailwind build scans. Tailwind finds a class by reading its full name in the source: one put together at runtime (`'text-'.$color.'-500'`) is never generated.

The table's own JavaScript needs no build step: Livewire puts it in the page's `<head>` with the first table. Under a Content Security Policy, give the app a nonce with `Vite::useCspNonce()` (as for Vite's own tags) and the script carries it.

## Publishing

The package works without publishing anything. Each of these copies files into your app, for you to change:

```bash
php artisan vendor:publish --tag=datatable-config   # config/datatable.php
php artisan vendor:publish --tag=datatable-views    # resources/views/vendor/datatable
php artisan vendor:publish --tag=datatable-lang     # lang/vendor/datatable
```

| Tag | What you get | When to publish it |
| --- | --- | --- |
| `datatable-config` | `config/datatable.php` | To change a default of every table; every key is described in [Configuration](../reference/configuration.md) |
| `datatable-views` | The Blade views, in `resources/views/vendor/datatable` | To change the markup itself; Laravel reads your copy instead of the package's |
| `datatable-lang` | The translations, in `lang/vendor/datatable` | To change the shipped translations, or add a language |

A published view no longer follows the package's updates: publish only the ones you change, and compare them with the package's after an upgrade.

## Translations

The package's texts are in English, and it ships pt_BR translations. They are JSON translations, keyed by the English text:

- to change one text, add its key to your app's own `lang/{locale}.json` (`lang/pt_BR.json`): it wins over the package's, key by key;
- to translate into another language, add the keys to `lang/{locale}.json`, or publish the translations and add a `lang/vendor/datatable/{locale}.json` next to `pt_BR.json`.

The package's `resources/lang/pt_BR.json` lists every key.

Next: [A first table](first-table.md).
