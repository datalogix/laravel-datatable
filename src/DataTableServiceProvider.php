<?php

namespace Datalogix\DataTable;

use Datalogix\DataTable\Console\Commands\PruneDataTableFiles;
use Datalogix\DataTable\Testing\DataTableTestingMixin;
use Datalogix\DataTable\View\Components\DataTable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Livewire\Features\SupportTesting\Testable;

class DataTableServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/datatable.php', 'datatable');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'datatable');
        // JSON only: the app's own lang/{locale}.json wins over these, key by key. A pagination.php added to the
        // translator's paths would instead have overridden the app's own pagination.php, for every paginator.
        // A copy published to lang/vendor/datatable (datatable-lang) is read after the package's, so it wins.
        $this->loadJsonTranslationsFrom(__DIR__.'/../resources/lang');
        $this->loadJsonTranslationsFrom($this->app->langPath('vendor/datatable'));

        Blade::component('datatable', DataTable::class);

        // Livewire::test(...)->searchDataTable(...), ->assertDataTableSees(...)...: only where an app runs its tests.
        if ($this->app->runningUnitTests()) {
            Testable::mixin(new DataTableTestingMixin);
        }

        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        $this->publishes([
            __DIR__.'/../config/datatable.php' => config_path('datatable.php'),
        ], 'datatable-config');

        $this->publishes([
            __DIR__.'/../resources/lang' => $this->app->langPath('vendor/datatable'),
        ], 'datatable-lang');

        // Laravel already looks in resources/views/vendor/datatable first: publishing copies them there to edit.
        $this->publishes([
            __DIR__.'/../resources/views' => resource_path('views/vendor/datatable'),
        ], 'datatable-views');

        if ($this->app->runningInConsole()) {
            $this->commands([
                PruneDataTableFiles::class,
            ]);
        }

        // Only once something asks for the schedule (schedule:run, schedule:list...), not on every request.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            if (config('datatable.prune_files.schedule', true)) {
                $schedule->command(PruneDataTableFiles::class)->hourly();
            }
        });
    }
}
