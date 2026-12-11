<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Support\ColumnType;
use Datalogix\DataTable\Support\ExactMatch;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\Database\Query\Grammars\SqlServerGrammar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(TestCase::class);

beforeEach(function () {
    Schema::create('exact_matches', function ($table) {
        $table->id();
        $table->string('code')->nullable();
        $table->decimal('price', 10, 2)->nullable();
        $table->boolean('active')->default(false);
        $table->uuid('token')->nullable();
        $table->date('day')->nullable();
    });
});

function matchesQuery(): Builder
{
    return (new class extends Model
    {
        protected $table = 'exact_matches';

        public $timestamps = false;

        protected $guarded = [];
    })->newQuery();
}

/**
 * @return array{0: string, 1: array<int, mixed>}
 */
function compileMatch(string $column, string|int|float|bool $value): array
{
    $query = matchesQuery();

    ExactMatch::apply($query, $column, $value);

    return [$query->toSql(), $query->getBindings()];
}

test('a value the column holds is compared as it is', function () {
    expect(compileMatch('code', '007'))->toBe(['select * from "exact_matches" where "code" = ?', ['007']]);
    expect(compileMatch('id', ' 10 '))->toBe(['select * from "exact_matches" where "id" = ?', [10]]);
    expect(compileMatch('id', '10.0'))->toBe(['select * from "exact_matches" where "id" = ?', [10]]);
    expect(compileMatch('price', '10'))->toBe(['select * from "exact_matches" where "price" = ?', ['10']]);
    expect(compileMatch('day', '2026-01-02'))->toBe(['select * from "exact_matches" where "day" = ?', ['2026-01-02']]);
});

test('a uuid column takes a uuid only', function () {
    // SQLite and MySQL keep a uuid as text: Postgres and SQL Server have a type of their own, which refuses "abc".
    expect(ColumnType::category('uuid'))->toBe('uuid');
    expect(ColumnType::category('uniqueidentifier'))->toBe('uuid');

    $valueFor = (new \ReflectionMethod(ExactMatch::class, 'valueFor'))->getClosure();

    expect($valueFor('uuid', '8F14E45F-CEEA-467A-9575-0A4D7A5F1C2B'))->toBe('8f14e45f-ceea-467a-9575-0a4d7a5f1c2b');
    expect($valueFor('uuid', 'abc'))->toBeNull();
});

test('true and false words match a boolean column', function () {
    // SQLite, like MySQL, keeps a boolean in a tinyint.
    expect(compileMatch('active', 'true'))->toBe(['select * from "exact_matches" where "active" = ?', [1]]);
    expect(compileMatch('active', '0'))->toBe(['select * from "exact_matches" where "active" = ?', [0]]);
});

test('a value the column cant hold matches nothing', function (string $column, string $value) {
    expect(compileMatch($column, $value))->toBe(['select * from "exact_matches" where 1 = 0', []]);
})->with('valuesTheColumnCantHold');

dataset('valuesTheColumnCantHold', fn () => [
    'a word for an integer' => ['id', 'abc'],
    'a number followed by text' => ['id', '12abc'],
    'a fraction for an integer' => ['id', '10.5'],
    'a number too big for an integer' => ['id', '1e30'],
    'a word for a decimal' => ['price', 'abc'],
    'a relative date' => ['day', 'now'],
    'a day the month does not have' => ['day', '2026-02-31'],
    'a word for a boolean' => ['active', 'maybe'],
]);

test('true and false in any case match where booleans are integers', function () {
    $valueFor = (new \ReflectionMethod(ExactMatch::class, 'valueFor'))->getClosure();

    expect($valueFor('integer', 'TRUE'))->toBe(1);
    expect($valueFor('integer', 'False'))->toBe(0);
});

test('a date time keeps its fraction of a second', function () {
    $valueFor = (new \ReflectionMethod(ExactMatch::class, 'valueFor'))->getClosure();

    expect($valueFor('date', '2026-01-02 10:00:00.5'))->toBe('2026-01-02 10:00:00.5');
});

test('it finds rows by value', function () {
    matchesQuery()->insert([
        ['code' => '10', 'price' => 10, 'active' => true],
        ['code' => 'abc', 'price' => 0, 'active' => false],
    ]);

    $count = function (string $column, string $value): int {
        $query = matchesQuery();
        ExactMatch::apply($query, $column, $value);

        return $query->count();
    };

    expect($count('price', '10.00'))->toBe(1);
    expect($count('active', 'true'))->toBe(1);
    expect($count('price', 'abc'))->toBe(0);
    expect($count('id', 'abc'))->toBe(0);
});

test('a decimal comma matches a decimal column', function () {
    app()->setLocale('pt_BR');
    matchesQuery()->insert(['code' => 'a', 'price' => 10.5]);

    $query = matchesQuery();
    ExactMatch::apply($query, 'price', '10,50');

    expect($query->getBindings())->toBe(['10.50']);
    expect($query->count())->toBe(1);
});

test('the type is read for the grammar in use without casting the column', function () {
    $this->withQueryGrammar(PostgresGrammar::class, function () {
        expect(compileMatch('price', '10'))->toBe(['select * from "exact_matches" where "price" = ?', ['10']]);
    });

    $this->withQueryGrammar(SqlServerGrammar::class, function () {
        expect(compileMatch('id', 'abc'))->toBe(['select * from [exact_matches] where 1 = 0', []]);
        expect(compileMatch('day', '2026-01-02 10:00:00'))->toBe(['select * from [exact_matches] where [day] = ?', ['2026-01-02 10:00:00']]);
    });
});

test('a date column takes no bare time and a time column no date', function () {
    $valueFor = (new \ReflectionMethod(ExactMatch::class, 'valueFor'))->getClosure();

    expect(ColumnType::category('timestamp'))->toBe('date');
    expect(ColumnType::category('time'))->toBe('time');

    // Written as Eloquent stores a date-time, which SQLite compares as text.
    expect($valueFor('date', '2026-01-02 10:00'))->toBe('2026-01-02 10:00:00');
    expect($valueFor('date', '2026-01-02T10:00'))->toBe('2026-01-02 10:00:00');
    expect($valueFor('date', '2026-01-02T10:00:30'))->toBe('2026-01-02 10:00:30');
    expect($valueFor('date', '10:00'))->toBeNull();
    expect($valueFor('time', '10:00'))->toBe('10:00');
    expect($valueFor('time', '2026-01-02'))->toBeNull();

    // Postgres refuses "10:00" for a date: it matches nothing instead of failing the page.
    $this->withQueryGrammar(PostgresGrammar::class, function () {
        expect(compileMatch('day', '10:00'))->toBe(['select * from "exact_matches" where 1 = 0', []]);
    });
});

test('a type not known to be one of the categories has none', function (string $type) {
    expect(ColumnType::category($type))->toBeNull();
})->with('typesWithoutCategory');

dataset('typesWithoutCategory', fn () => array_combine($types = ['jsonb', 'inet', 'interval', 'xml', 'ntext', 'mood'], array_map(fn (string $type): array => [$type], $types)));

test('a text type is in the text category', function (string $type) {
    expect(ColumnType::category($type))->toBe('text');
})->with('textTypes');

dataset('textTypes', fn () => array_combine($types = ['varchar', 'text', 'nvarchar', 'bpchar', 'citext', 'enum'], array_map(fn (string $type): array => [$type], $types)));

test('only true false one and zero match a boolean on every database', function () {
    $valueFor = (new \ReflectionMethod(ExactMatch::class, 'valueFor'))->getClosure();

    expect($valueFor('boolean', 'TRUE'))->toBeTrue();
    expect($valueFor('boolean', '0'))->toBeFalse();
});

test('other boolean words match neither a boolean nor an integer', function (string $word) {
    $valueFor = (new \ReflectionMethod(ExactMatch::class, 'valueFor'))->getClosure();

    expect($valueFor('boolean', $word))->toBeNull();
    expect($valueFor('integer', $word))->toBeNull();
})->with('otherBooleanWords');

dataset('otherBooleanWords', fn () => array_combine($words = ['yes', 'no', 'on', 'off'], array_map(fn (string $word): array => [$word], $words)));

test('a column whose type cant be read is compared as text on postgres and sql server', function () {
    $this->withQueryGrammar(PostgresGrammar::class, function () {
        expect(compileMatch('meta', 'abc'))->toBe(['select * from "exact_matches" where "meta"::text = ?', ['abc']]);
    });

    $this->withQueryGrammar(SqlServerGrammar::class, function () {
        expect(compileMatch('meta', 'abc'))->toBe(['select * from [exact_matches] where cast([meta] as nvarchar(max)) = ?', ['abc']]);
    });

    expect(compileMatch('meta', 'abc'))->toBe(['select * from "exact_matches" where "meta" = ?', ['abc']]);
});

test('a boolean for a column whose type cant be read is compared as it is on postgres', function () {
    $this->withQueryGrammar(PostgresGrammar::class, function () {
        expect(compileMatch('meta', true))->toBe(['select * from "exact_matches" where "meta" = ?', [true]]);
    });
});

test('a select option is matched as the column value one or several', function () {
    $this->withQueryGrammar(PostgresGrammar::class, function () {
        $filter = SelectFilter::make('is_admin')->options(['1' => 'Yes', '0' => 'No']);

        $single = Post::query();
        $filter->apply($single, DataTableState::fromArray(['filters' => ['is_admin' => '1']]));

        expect($single->toSql())->toEndWith('where "is_admin" = ?');

        $several = Post::query();
        $filter->multiple()->apply($several, DataTableState::fromArray(['filters' => ['is_admin' => ['1', '0']]]));

        expect($several->toSql())->toEndWith('where "is_admin" in (?, ?)');
    });
});

test('a type that couldnt be read is read again later', function () {
    expect(ColumnType::of(matchesQuery(), 'exact_matches_created_later.day'))->toBeNull();

    Schema::create('exact_matches_created_later', fn ($table) => $table->date('day'));

    expect(ColumnType::of(matchesQuery(), 'exact_matches_created_later.day'))->toBe('date');
});

test('a type read once is kept in the cache, so the next process does not ask the schema again', function () {
    expect(ColumnType::of(matchesQuery(), 'exact_matches.id'))->toBe('integer');

    // As a new request would start: nothing remembered in the process.
    (new \ReflectionProperty(ColumnType::class, 'types'))->setValue(null, []);
    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    expect(ColumnType::of(matchesQuery(), 'exact_matches.id'))->toBe('integer')
        ->and($queries)->toBe(0);
});

test('a date or time out of range matches nothing', function () {
    Schema::table('exact_matches', fn ($table) => $table->time('opens_at')->nullable());

    expect(compileMatch('day', '2026-13-01'))->toBe(['select * from "exact_matches" where 1 = 0', []]);
    expect(compileMatch('opens_at', '25:00'))->toBe(['select * from "exact_matches" where 1 = 0', []]);
});

test('a json path an expression or an alias has no type', function (string $column) {
    expect(ColumnType::of(matchesQuery(), $column))->toBeNull();
})->with('columnsWithoutType');

dataset('columnsWithoutType', fn () => [
    'a json path' => ['meta->price'],
    'an expression' => ['lower(code)'],
    'an alias' => ['code as c'],
]);
