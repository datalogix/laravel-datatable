<?php

/*
 * Installs Pest's browser plugin for `composer test:browser` without writing it into composer.json: it needs PHP 8.4
 * (Pest 5), while the package and its CI run on PHP 8.2 too. Composer works on a copy of composer.json and its lock
 * (composer.browser.json, deleted afterwards), installing into the same vendor directory; a later `composer install`
 * takes the plugin out again.
 */

use Composer\InstalledVersions;

$root = dirname(__DIR__, 2);

require $root.'/vendor/autoload.php';

if (InstalledVersions::isInstalled('pestphp/pest-plugin-browser')) {
    exit(0);
}

$copies = ['composer.json' => 'composer.browser.json', 'composer.lock' => 'composer.browser.lock'];

foreach ($copies as $from => $to) {
    if (is_file("{$root}/{$from}")) {
        copy("{$root}/{$from}", "{$root}/{$to}");
    }
}

$composer = getenv('COMPOSER_BINARY') ?: 'composer';

passthru(
    'COMPOSER=composer.browser.json '.escapeshellarg($composer).' require --dev --no-interaction --no-progress --no-scripts '
    .escapeshellarg('pestphp/pest-plugin-browser:^5.3').' --working-dir='.escapeshellarg($root),
    $status,
);

foreach ($copies as $to) {
    @unlink("{$root}/{$to}");
}

exit($status);
