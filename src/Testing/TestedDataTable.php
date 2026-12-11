<?php

namespace Datalogix\DataTable\Testing;

use Datalogix\DataTable\Columns\EditableColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Support\DataTableBuilderResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Features\SupportTesting\Testable;
use LogicException;
use PHPUnit\Framework\Assert as PHPUnit;

/**
 * What DataTableTestingMixin reads of a table under test: its builder, state and rows, through the component.
 *
 * @internal
 */
class TestedDataTable
{
    /**
     * Where $field of $key's table state is, as Livewire::test()->set() takes it.
     */
    public static function statePath(Testable $test, string $key, string $field): string
    {
        [$builder] = static::table($test, $key);

        // As InteractsWithDataTableState::dataTableStatePath() has it: a table without a name sits at the root.
        return 'dataTableStates.'.($builder->name ? "{$builder->name}.{$field}" : $field);
    }

    /**
     * The Livewire test a testing macro runs on: what its closure is bound to.
     */
    public static function testable(object $value): Testable
    {
        return $value instanceof Testable ? $value : throw new LogicException('A data table testing method is called on Livewire::test().');
    }

    /**
     * $key's builder, and its state as the component has it now.
     *
     * @return array{0: DataTableBuilder, 1: DataTableState}
     */
    public static function table(Testable $test, string $key): array
    {
        $component = $test->instance();

        if (! method_exists($component, 'resolveDataTableState')) {
            throw new LogicException($component::class.' does not use InteractsWithDataTable.');
        }

        $builder = DataTableBuilderResolver::resolve($component, $key);

        return [$builder, $component->resolveDataTableState($builder)];
    }

    /**
     * The keys of the records $key's table lists on its current page.
     *
     * @return array<int, int|string>
     */
    public static function shownKeys(Testable $test, string $key): array
    {
        [$builder, $state] = static::table($test, $key);
        $rows = $builder->paginate($state);
        $rows = $rows instanceof LengthAwarePaginator ? $rows->items() : $rows;

        return array_map(static fn (mixed $row): int|string => static::key($builder->recordKey($row)), Collection::wrap($rows)->all());
    }

    public static function actionShows(Testable $test, string $key, string $name, Model|int|string $record): bool
    {
        [$builder] = static::table($test, $key);
        $action = $builder->findAction($name);
        $record = $builder->resolveRecord($record instanceof Model ? $record->getKey() : $record);

        PHPUnit::assertNotNull($action, "Data table [{$key}] has no action named [{$name}].");
        PHPUnit::assertNotNull($record, "Data table [{$key}] doesn't list that record.");

        return $action->isVisible($record) && $action->isAuthorized($record);
    }

    /**
     * $key's editable column $name and the record, as updateDataTableCell() finds them.
     *
     * @return array{0: EditableColumn, 1: mixed}
     */
    public static function editableCell(Testable $test, string $key, string $name, Model|int|string $record): array
    {
        [$builder] = static::table($test, $key);
        $column = collect($builder->getColumns())->first(fn ($column): bool => $column->getName() === $name);
        $record = $builder->resolveRecord($record instanceof Model ? $record->getKey() : $record);

        PHPUnit::assertInstanceOf(EditableColumn::class, $column, "Data table [{$key}] has no editable column named [{$name}].");
        PHPUnit::assertNotNull($record, "Data table [{$key}] doesn't list that record.");

        return [$column, $record];
    }

    /**
     * @return array<int, int|string>
     */
    public static function keys(iterable $records): array
    {
        $keys = [];

        foreach ($records as $record) {
            if (is_iterable($record)) {
                array_push($keys, ...static::keys($record));
            } else {
                $keys[] = static::key($record instanceof Model ? $record->getKey() : $record);
            }
        }

        return $keys;
    }

    /**
     * A key as the database gives it back: "7" and 7 are the same record.
     */
    public static function key(mixed $key): int|string
    {
        return is_numeric($key) && (string) (int) $key === (string) $key ? (int) $key : (string) $key;
    }
}
