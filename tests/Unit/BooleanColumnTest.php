<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\BooleanColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Query\Grammars\Grammar;
use Illuminate\Database\Query\Grammars\MySqlGrammar;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Database\Query\Grammars\SqlServerGrammar;
use Illuminate\Support\Facades\DB;

uses(TestCase::class, RendersTallKitStubs::class);

test('build renders the check icon for true', function () {
    $column = BooleanColumn::make('is_admin');

    $html = $column->build(['is_admin' => true]);

    $this->assertStringContainsString('name="check"', $html);
    $this->assertStringContainsString('text-green-500', $html);
});

test('build renders the close icon for false', function () {
    $column = BooleanColumn::make('is_admin');

    $html = $column->build(['is_admin' => false]);

    $this->assertStringContainsString('name="close"', $html);
    $this->assertStringContainsString('text-red-500', $html);
});

test('build renders the minus icon for null', function () {
    $column = BooleanColumn::make('is_admin');

    $html = $column->build(['is_admin' => null]);

    $this->assertStringContainsString('name="minus"', $html);
    $this->assertStringContainsString('text-zinc-400', $html);
});

test('export value writes true and false as one and zero', function () {
    $column = BooleanColumn::make('is_admin');

    expect($column->exportValue(['is_admin' => true]))->toBe(1);
    expect($column->exportValue(['is_admin' => false]))->toBe(0);
    expect($column->exportValue(['is_admin' => null]))->toBeNull();
});

test('build labels the icon for screen readers', function () {
    $column = BooleanColumn::make('is_admin');

    $this->assertStringContainsString('aria-label="Yes"', $column->build(['is_admin' => true]));
    $this->assertStringContainsString('aria-label="No"', $column->build(['is_admin' => false]));
    $this->assertStringNotContainsString('aria-label', $column->build(['is_admin' => null]));

    app()->setLocale('pt_BR');

    $this->assertStringContainsString('aria-label="Sim"', $column->build(['is_admin' => true]));
});

/**
 * @return array<string, array{0: class-string<Grammar>, 1: string, 2: string}>
 */
dataset('summaryGrammars', fn () => [
    'Postgres casts to int' => [PostgresGrammar::class, '"is_admin"', '"is_admin"::int'],
    'SQL Server casts to int' => [SqlServerGrammar::class, '[is_admin]', 'cast([is_admin] as int)'],
    'SQLite reads it as it is' => [SQLiteGrammar::class, '"is_admin"', '"is_admin"'],
    'MySQL reads it as it is' => [MySqlGrammar::class, '`is_admin`', '`is_admin`'],
]);

test('a boolean summary reads the column as an integer where the database needs it', function (string $grammar, string $column, string $expected) {
    expect(BooleanColumn::make('is_admin')->summaryExpression($column, new $grammar(DB::connection())))->toBe($expected);
})->with('summaryGrammars');

test('a boolean sum counts the true ones and its average is their share', function () {
    $column = BooleanColumn::make('is_admin');

    foreach ([true, true, false, false] as $isAdmin) {
        Post::forceCreate(['title' => 'x', 'is_admin' => $isAdmin]);
    }

    $summaries = DataTableBuilder::make(key: 'boolean-summary')
        ->for(Post::class)
        ->column($column->summarize('sum', 'avg'))
        ->getSummaryValues(DataTableState::fromArray([]));

    expect($summaries['is_admin'])->toEqual(['sum' => 2, 'avg' => 0.5]);
});

test('icons and classes default to a green check, a red cross and a grey dash', function () {
    $column = BooleanColumn::make('is_published');

    expect([$column->getIcon(true), $column->getIcon(false), $column->getIcon(null)])->toBe(['check', 'close', 'minus'])
        ->and([$column->getIconClass(true), $column->getIconClass(false), $column->getIconClass(null)])
        ->toBe(['text-green-500', 'text-red-500', 'text-zinc-400']);
});

test('icons and classes can be changed one value at a time', function () {
    $column = BooleanColumn::make('is_published')
        ->icons(true: 'thumb-up', null: null)
        ->classes(false: 'text-amber-500');

    expect([$column->getIcon(true), $column->getIcon(false), $column->getIcon(null)])->toBe(['thumb-up', 'close', null])
        ->and($column->getIconClass(false))->toBe('text-amber-500');

    $html = $column->build(['is_published' => true]);

    $this->assertStringContainsString('name="thumb-up"', $html);
    $this->assertStringContainsString('class="text-green-500"', $html);
    expect(trim($column->build(['is_published' => null])))->toBe('');
});
