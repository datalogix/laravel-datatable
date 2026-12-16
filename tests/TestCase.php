<?php

namespace Datalogix\DataTable\Tests;

use Datalogix\DataTable\DataTableServiceProvider;
use Datalogix\DataTable\Support\ColumnType;
use Datalogix\DataTable\Support\RelationPath;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Support\FixturesServiceProvider;
use Datalogix\DataTable\Tests\Support\OverrideFlags;
use Illuminate\Database\Query\Grammars\Grammar;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as BaseTestCase;
use TALLKit\Facades\TALLKit as TALLKitFacade;
use TALLKit\TALLKit;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Jobs run on the sync queue and exports written in the request would otherwise leave their files in
        // testbench's real storage, where they outlive the test.
        Storage::fake('local');

        // A test that forgot its finally block must not leave an override on for every test after it.
        OverrideFlags::reset();

        // Column types are cached for the whole process: a table recreated by another test could be read with the old type.
        (new \ReflectionProperty(ColumnType::class, 'types'))->setValue(null, []);

        // Relation paths are cached per model class and path for the whole process too: a model class reused by another
        // test (with relations registered by resolveRelationUsing(), say) could be walked with the old answer.
        (new \ReflectionProperty(RelationPath::class, 'walked'))->setValue(null, []);

        Schema::create('posts', function ($table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->nullable();
            $table->boolean('is_admin')->default(false);
            $table->timestamps();
        });
    }

    /**
     * The session key a Livewire component's table persists its state under.
     */
    protected function dataTableSessionKey(string $component, string $key = 'posts'): string
    {
        return 'datatable.'.app('livewire.finder')->normalizeName($component).".{$key}.state";
    }

    /**
     * What the first data table in $html hands its Alpine component (x-data="datalogixDataTable(...)"): key, modals,
     * columnFilterModels. Js::from() writes it as JSON.parse('...'): a JavaScript string to read before the JSON in it.
     *
     * @return array<string, mixed>
     */
    protected function dataTableConfig(string $html): array
    {
        $this->assertMatchesRegularExpression('/x-data="datalogixDataTable\(JSON\.parse\(\'(.*?)\'\)\)"/', $html);

        preg_match('/x-data="datalogixDataTable\(JSON\.parse\(\'(.*?)\'\)\)"/', $html, $match);

        return json_decode(json_decode('"'.$match[1].'"', flags: JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Creates $count posts titled "Post 1", "Post 2"...
     */
    protected function createPosts(int $count, ?string $slug = null): void
    {
        for ($i = 1; $i <= $count; $i++) {
            Post::create(['title' => "Post {$i}", 'slug' => $slug]);
        }
    }

    /**
     * Runs $callback with the connection compiling SQL for another database (Postgres, MySQL...), to check the
     * SQL written for it without that database. Every query started inside uses it, nested ones included.
     *
     * @param  class-string<Grammar>  $grammar
     */
    protected function withQueryGrammar(string $grammar, \Closure $callback): void
    {
        $connection = $this->app['db']->connection();
        $connection->setQueryGrammar(new $grammar($connection));

        try {
            $callback();
        } finally {
            $connection->useDefaultQueryGrammar();
        }
    }

    /**
     * The file a Livewire export or download call sent the browser to: it goes to a signed URL that streams it.
     */
    protected function followDownload(Testable $test): TestResponse
    {
        return $this->get($test->effects['redirect'] ?? $this->fail('The call did not send the browser to a download.'));
    }

    protected function getPackageProviders($app): array
    {
        return [
            DataTableServiceProvider::class,
            FixturesServiceProvider::class,
            LivewireServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));

        // A fresh in-memory SQLite database for every test.
        $app['config']->set('database.default', 'testing');

        // What the package logs (a failed job, say) would otherwise land in testbench's storage/logs/laravel.log.
        $app['config']->set('logging.default', 'null');

        // Each `pest --parallel` process (TEST_TOKEN) compiles views in a folder of its own: RendersTallKitStubs clears
        // the compiled views, which would otherwise pull them from under the other processes.
        $compiled = $app->storagePath('framework/views/'.(getenv('TEST_TOKEN') ?: 'serial'));
        File::ensureDirectoryExists($compiled);
        $app['config']->set('view.compiled', $compiled);

        // The views call tallkit's TALLKit facade, which tallkit's service provider binds and aliases: the tests don't
        // load that provider, so the real class and facade are wired here by hand.
        $app->singleton(TALLKit::class);
        $app->alias(TALLKit::class, 'tallkit');

        if (! class_exists('TALLKit')) {
            class_alias(TALLKitFacade::class, 'TALLKit');
        }
    }
}
