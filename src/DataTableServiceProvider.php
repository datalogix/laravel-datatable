<?php

namespace Datalogix\DataTable;

use Datalogix\DataTable\Console\Commands\PruneDataTableFiles;
use Datalogix\DataTable\View\Components\DataTable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class DataTableServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/datatable.php', 'datatable');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'datatable');
        $this->loadJsonTranslationsFrom(__DIR__.'/../resources/lang');

        $this->callAfterResolving('translator', fn ($translator) => $translator->addPath(__DIR__.'/../resources/lang'));

        Blade::component('datatable', DataTable::class);

        $this->publishes([
            __DIR__.'/../config/datatable.php' => config_path('datatable.php'),
        ], 'datatable-config');

        $this->publishes([
            __DIR__.'/../resources/lang/pt_BR/pagination.php' => lang_path('pt_BR/pagination.php'),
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
