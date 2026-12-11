<?php

namespace Datalogix\DataTable\Tests\Support;

use Illuminate\Support\ServiceProvider;

class FixturesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../Fixtures', 'fixtures');
    }
}
