<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use ParseError;
use ReflectionProperty;
use Symfony\Component\Finder\Finder;
use TALLKit\TALLKit as TALLKitClass;
use TALLKit\TALLKitServiceProvider;

abstract class ViewsCompileWithTallKitTestCase extends TestCase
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
}

uses(ViewsCompileWithTallKitTestCase::class);

beforeEach(function () {
    // tallkit keeps the icons it resolves (and their manifest) under storage/app/tallkit: pointed at the fake local
    // disk, so nothing is left in testbench's real storage, and its manifest read from there, not from a cache of
    // another storage path.
    $this->app->useStoragePath(Storage::disk('local')->path('storage'));
    viewsCompileWithTallKitResetTallKitIconManifest();
});

afterEach(function () {
    viewsCompileWithTallKitResetTallKitIconManifest();

});

test('every view compiles to valid php with tallkit', function () {
    $files = Finder::create()->files()->in(__DIR__.'/../../resources/views')->name('*.blade.php');

    expect($files)->not->toBeEmpty();

    foreach ($files as $file) {
        try {
            token_get_all(Blade::compileString($file->getContents()), TOKEN_PARSE);
        } catch (ParseError $e) {
            $this->fail("[{$file->getRelativePathname()}] doesn't compile with tallkit: {$e->getMessage()}");
        }
    }
});

test('no blade directive sits inside a tk tag', function () {
    $found = [];

    foreach (Finder::create()->files()->in(__DIR__.'/../../resources/views')->name('*.blade.php') as $file) {
        // A tag ends at the first ">" outside quotes, so "=>" in a bound attribute doesn't cut it short. Blade comments
        // go first: an apostrophe in one ("doesn't") would open a quote that never closes.
        $contents = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $file->getContents());
        preg_match_all('/<tk:[\w.-]+(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/s', $contents, $tags);

        foreach ($tags[0] as $tag) {
            $unquoted = preg_replace('/"[^"]*"|\'[^\']*\'/s', '""', $tag);

            if (preg_match('/(?<![\w:-])@(?!class\b|style\b)[a-zA-Z]+/', $unquoted, $directive)) {
                $found[] = "{$directive[0]} ({$file->getRelativePathname()})";
            }
        }
    }

    expect($found)->toBe([]);
});

/**
 * tallkit caches its icon manifest for the whole process, read from the storage path of the time.
 */
function viewsCompileWithTallKitResetTallKitIconManifest(): void
{
    (new ReflectionProperty(TALLKitClass::class, 'iconManifest'))->setValue(null, null);
}
