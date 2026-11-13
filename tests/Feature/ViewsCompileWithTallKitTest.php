<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use ParseError;
use Symfony\Component\Finder\Finder;
use TALLKit\TALLKitServiceProvider;

/**
 * The other tests render `<tk:...>` tags as inert markup, which hides what tallkit's compiler can't take (a Blade
 * directive inside a tag): every view is compiled here with tallkit's own compiler and parsed as PHP.
 */
class ViewsCompileWithTallKitTest extends TestCase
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

    public function test_every_view_compiles_to_valid_php_with_tallkit(): void
    {
        $files = Finder::create()->files()->in(__DIR__.'/../../resources/views')->name('*.blade.php');

        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            try {
                token_get_all(Blade::compileString($file->getContents()), TOKEN_PARSE);
            } catch (ParseError $e) {
                $this->fail("[{$file->getRelativePathname()}] doesn't compile with tallkit: {$e->getMessage()}");
            }
        }
    }
}
