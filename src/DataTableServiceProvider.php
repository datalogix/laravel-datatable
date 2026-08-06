<?php

namespace Datalogix\DataTable;

use Datalogix\DataTable\View\Components\DataTable;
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

        Blade::component('datatable', DataTable::class);

        $this->publishes([
            __DIR__.'/../config/datatable.php' => config_path('datatable.php'),
        ], 'datatable-config');
    }
}
