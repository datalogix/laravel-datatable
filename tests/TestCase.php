<?php

namespace Datalogix\DataTable\Tests;

use Datalogix\DataTable\DataTableServiceProvider;
use Datalogix\DataTable\Support\ColumnType;
use Datalogix\DataTable\Tests\Support\FixturesServiceProvider;
use Datalogix\DataTable\Tests\Support\TallKitFacadeStub;
use GrahamCampbell\TestBench\AbstractPackageTestCase;
use Illuminate\Database\Query\Grammars\Grammar;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Livewire\LivewireServiceProvider;

abstract class TestCase extends AbstractPackageTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Column types are cached for the whole process: a table recreated by another test could be read with the old type.
        (new \ReflectionProperty(ColumnType::class, 'types'))->setValue(null, []);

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

        // The views call tallkit's TALLKit facade, whose alias tallkit's service provider registers: the tests don't load it.
        if (! class_exists('TALLKit')) {
            class_alias(TallKitFacadeStub::class, 'TALLKit');
        }
    }
}
