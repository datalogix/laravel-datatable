<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableServiceProvider;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use LogicException;
use Throwable;

class DataTableServiceProviderTest extends TestCase
{
    public function test_the_package_configuration_is_merged_with_its_documented_defaults(): void
    {
        $this->assertSame(15, config('datatable.per_page'));
        $this->assertSame([5, 10, 15, 20, 30, 50, 100], config('datatable.per_page_options'));
        $this->assertSame('No records found.', config('datatable.empty_message'));
        $this->assertTrue(config('datatable.loading'));
        $this->assertSame('local', config('datatable.export.disk'));
        $this->assertSame(3600, config('datatable.export.job_status.ttl'));
        $this->assertSame(3600, config('datatable.import.job_status.ttl'));
    }

    public function test_the_package_views_are_registered_under_the_datatable_namespace(): void
    {
        $this->assertTrue(View::exists('datatable::datatable'));
        $this->assertTrue(View::exists('datatable::header'));
        $this->assertFalse(View::exists('datatable::this-view-does-not-exist'));
    }

    public function test_the_x_datatable_blade_component_is_registered(): void
    {
        $builder = DataTableBuilder::make(name: 'service-provider-test')
            ->for(Post::class)
            ->column(TextColumn::make('title'));

        try {
            Blade::render('<x-datatable :builder="$builder" />', ['builder' => $builder]);
            $this->fail('Expected rendering <x-datatable> outside of a Livewire component to fail.');
        } catch (Throwable $exception) {
            $message = $exception->getMessage();
            $previous = $exception->getPrevious();

            // If the component were NOT registered, Blade would complain about an
            // unknown/unresolvable component tag instead of reaching our own
            // "must be rendered inside a Livewire component" guard.
            $this->assertStringNotContainsString('Unable to locate a class or view', $message);

            $this->assertTrue(
                str_contains($message, 'must be rendered inside a Livewire component')
                    || ($previous instanceof LogicException && str_contains($previous->getMessage(), 'must be rendered inside a Livewire component'))
            );
        }
    }

    public function test_the_config_file_is_registered_for_publishing(): void
    {
        $configPaths = ServiceProvider::pathsToPublish(DataTableServiceProvider::class, 'datatable-config');

        $this->assertNotEmpty($configPaths);

        foreach ($configPaths as $source => $destination) {
            $this->assertFileExists($source);
            $this->assertStringEndsWith('datatable.php', $destination);
        }
    }

    public function test_the_package_does_not_override_the_apps_own_pagination_translations(): void
    {
        // A real lang/pt_BR/pagination.php of the app, read from disk the way Laravel reads it.
        $file = $this->app->langPath('pt_BR/pagination.php');
        File::ensureDirectoryExists(dirname($file));
        File::put($file, "<?php return ['previous' => 'APP_PREV'];");

        try {
            $this->app->setLocale('pt_BR');

            $this->assertSame('APP_PREV', __('pagination.previous'));
            $this->assertFalse(File::exists(__DIR__.'/../../resources/lang/pt_BR/pagination.php'));
        } finally {
            File::delete($file);
        }
    }

    public function test_the_results_count_is_pluralized_in_english_and_portuguese(): void
    {
        $this->assertSame('results', trans_choice('result|results', 0));
        $this->assertSame('result', trans_choice('result|results', 1));

        $this->app->setLocale('pt_BR');

        $this->assertSame('resultados', trans_choice('result|results', 0));
        $this->assertSame('resultado', trans_choice('result|results', 1));
        $this->assertSame('resultados', trans_choice('result|results', 40));
        $this->assertSame('Página anterior', __('Previous page'));
    }

    public function test_the_prune_files_console_command_is_registered(): void
    {
        $this->assertArrayHasKey('datatable:prune-files', Artisan::all());
    }

    public function test_the_prune_files_command_is_scheduled_to_run_hourly(): void
    {
        $schedule = $this->app->make(Schedule::class);

        $matching = collect($schedule->events())
            ->first(fn ($event) => str_contains($event->command, 'datatable:prune-files'));

        $this->assertNotNull($matching, 'Expected the datatable:prune-files command to be scheduled.');
        $this->assertSame('0 * * * *', $matching->getExpression());
    }

    public function test_the_prune_files_schedule_can_be_turned_off(): void
    {
        config(['datatable.prune_files.schedule' => false]);
        $this->app->forgetInstance(Schedule::class);

        $schedule = $this->app->make(Schedule::class);

        $this->assertNull(collect($schedule->events())->first(fn ($event) => str_contains($event->command, 'datatable:prune-files')));
    }

    public function test_the_schedule_is_not_built_while_the_app_boots(): void
    {
        $this->assertFalse($this->app->resolved(Schedule::class));
    }

    public function test_the_translations_can_be_published_and_the_published_copy_wins(): void
    {
        $paths = ServiceProvider::pathsToPublish(DataTableServiceProvider::class, 'datatable-lang');

        $this->assertSame([realpath(__DIR__.'/../../resources/lang')], array_map('realpath', array_keys($paths)));
        $this->assertSame([$this->app->langPath('vendor/datatable')], array_values($paths));

        File::ensureDirectoryExists($this->app->langPath('vendor/datatable'));
        File::put($this->app->langPath('vendor/datatable/pt_BR.json'), json_encode(['Settings' => 'Ajustes']));

        try {
            $this->refreshApplication();
            $this->app->setLocale('pt_BR');

            $this->assertSame('Ajustes', __('Settings'));
            $this->assertSame('Sim', __('Yes'));
        } finally {
            File::deleteDirectory($this->app->langPath('vendor'));
        }
    }

    public function test_the_views_can_be_published_to_be_customized(): void
    {
        $paths = ServiceProvider::pathsToPublish(DataTableServiceProvider::class, 'datatable-views');

        $this->assertSame([realpath(__DIR__.'/../../resources/views')], array_map('realpath', array_keys($paths)));
        $this->assertSame([resource_path('views/vendor/datatable')], array_values($paths));
    }
}
