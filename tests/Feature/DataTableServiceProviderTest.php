<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableServiceProvider;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\ViewException;

uses(TestCase::class);

test('the package configuration is merged with its documented defaults', function () {
    expect(config('datatable.per_page'))->toBe(15);
    expect(config('datatable.per_page_options'))->toBe([5, 10, 15, 20, 30, 50, 100]);
    expect(config('datatable.empty_message'))->toBe('No records found.');
    expect(config('datatable.loading'))->toBeTrue();
    expect(config('datatable.export.disk'))->toBe('local');
    expect(config('datatable.export.job_status.ttl'))->toBe(3600);
    expect(config('datatable.import.job_status.ttl'))->toBe(3600);
});

test('the package views are registered under the datatable namespace', function () {
    expect(View::exists('datatable::datatable'))->toBeTrue();
    expect(View::exists('datatable::header'))->toBeTrue();
    expect(View::exists('datatable::this-view-does-not-exist'))->toBeFalse();
});

test('the x datatable blade component is registered', function () {
    $builder = DataTableBuilder::make(name: 'service-provider-test')
        ->for(Post::class)
        ->column(TextColumn::make('title'));

    // Our own guard is reached: were the component not registered, Blade would complain about an
    // unknown component tag ("Unable to locate a class or view") instead.
    $this->expectException(ViewException::class);
    $this->expectExceptionMessage('The <x-datatable> component must be rendered inside a Livewire component.');

    Blade::render('<x-datatable :builder="$builder" />', ['builder' => $builder]);
});

test('the config file is published to the apps config directory', function () {
    $paths = ServiceProvider::pathsToPublish(DataTableServiceProvider::class, 'datatable-config');

    expect(array_map(realpath(...), array_keys($paths)))->toBe([realpath(__DIR__.'/../../config/datatable.php')]);
    expect(array_values($paths))->toBe([config_path('datatable.php')]);
});

test('the package does not override the apps own pagination translations', function () {
    // A real lang/pt_BR/pagination.php of the app, read from disk the way Laravel reads it.
    $file = $this->app->langPath('pt_BR/pagination.php');
    $existed = File::isDirectory(dirname($file));
    File::ensureDirectoryExists(dirname($file));
    File::put($file, "<?php return ['previous' => 'APP_PREV'];");

    try {
        $this->app->setLocale('pt_BR');

        expect(__('pagination.previous'))->toBe('APP_PREV');
        expect(File::exists(__DIR__.'/../../resources/lang/pt_BR/pagination.php'))->toBeFalse();
    } finally {
        File::delete($file);
        if (! $existed) {
            File::deleteDirectory(dirname($file));
        }
    }
});

test('the prune files command is scheduled to run hourly', function () {
    $schedule = $this->app->make(Schedule::class);

    $matching = collect($schedule->events())
        ->first(fn ($event) => str_contains($event->command, 'datatable:prune-files'));

    expect($matching)->not->toBeNull('Expected the datatable:prune-files command to be scheduled.');
    expect($matching->getExpression())->toBe('0 * * * *');
});

test('the prune files schedule can be turned off', function () {
    config(['datatable.prune_files.schedule' => false]);
    $this->app->forgetInstance(Schedule::class);

    $schedule = $this->app->make(Schedule::class);

    expect(collect($schedule->events())->first(fn ($event) => str_contains($event->command, 'datatable:prune-files')))->toBeNull();
});

test('the schedule is not built while the app boots', function () {
    expect($this->app->resolved(Schedule::class))->toBeFalse();
});

test('the translations can be published and the published copy wins', function () {
    $paths = ServiceProvider::pathsToPublish(DataTableServiceProvider::class, 'datatable-lang');

    expect(array_map(realpath(...), array_keys($paths)))->toBe([realpath(__DIR__.'/../../resources/lang')]);
    expect(array_values($paths))->toBe([$this->app->langPath('vendor/datatable')]);

    File::ensureDirectoryExists($this->app->langPath('vendor/datatable'));
    File::put($this->app->langPath('vendor/datatable/pt_BR.json'), json_encode(['Settings' => 'Ajustes']));

    try {
        $this->refreshApplication();
        $this->app->setLocale('pt_BR');

        expect(__('Settings'))->toBe('Ajustes');
        expect(__('Yes'))->toBe('Sim');
    } finally {
        // Only what this test created: an app's own lang/vendor folder (other packages' copies) stays.
        File::deleteDirectory($this->app->langPath('vendor/datatable'));
        if (File::isEmptyDirectory($this->app->langPath('vendor'))) {
            File::deleteDirectory($this->app->langPath('vendor'));
        }
    }
});

test('the views can be published to be customized', function () {
    $paths = ServiceProvider::pathsToPublish(DataTableServiceProvider::class, 'datatable-views');

    expect(array_map(realpath(...), array_keys($paths)))->toBe([realpath(__DIR__.'/../../resources/views')]);
    expect(array_values($paths))->toBe([resource_path('views/vendor/datatable')]);
});
