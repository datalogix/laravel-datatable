<?php

namespace Datalogix\DataTable\Testing;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Livewire\Features\SupportTesting\Testable;
use PHPUnit\Framework\Assert as PHPUnit;

/**
 * Methods added to Livewire::test() for an app to drive and check its tables, by table key (the method that
 * returns the builder), without knowing where their state lives:
 *
 *     Livewire::test(Posts::class)
 *         ->searchDataTable('posts', 'laravel')
 *         ->filterDataTable('posts', 'status', 'published')
 *         ->assertDataTableSees('posts', $published)
 *         ->assertDataTableDoesntSee('posts', $draft)
 *         ->callDataTableAction('posts', 'delete', $published);
 *
 * Registered while the app runs its tests (APP_ENV=testing).
 *
 * @mixin Testable
 */
class DataTableTestingMixin
{
    public function searchDataTable(): Closure
    {
        return function (string $key, string $search): Testable {
            $test = TestedDataTable::testable($this);

            return $test->set(TestedDataTable::statePath($test, $key, 'search'), $search);
        };
    }

    public function filterDataTable(): Closure
    {
        return function (string $key, string $filter, mixed $value): Testable {
            $test = TestedDataTable::testable($this);

            return $test->set(TestedDataTable::statePath($test, $key, 'filters').'.'.$filter, $value);
        };
    }

    public function sortDataTable(): Closure
    {
        return function (string $key, string $column, bool $multiple = false): Testable {
            $test = TestedDataTable::testable($this);

            return $test->call('sortDataTableBy', $key, $column, $multiple);
        };
    }

    public function pageDataTable(): Closure
    {
        return function (string $key, int $page): Testable {
            $test = TestedDataTable::testable($this);

            return $test->call('pageDataTableTo', $key, $page);
        };
    }

    public function callDataTableAction(): Closure
    {
        return function (string $key, string $action, Model|int|string $record): Testable {
            $test = TestedDataTable::testable($this);

            return $test->call('runDataTableAction', $key, $action, $record instanceof Model ? $record->getKey() : $record);
        };
    }

    public function callDataTableBulkAction(): Closure
    {
        return function (string $key, string $action, iterable $records): Testable {
            $test = TestedDataTable::testable($this);

            return $test->call('runDataTableBulkAction', $key, $action, TestedDataTable::keys($records), false);
        };
    }

    public function assertDataTableSees(): Closure
    {
        return function (string $key, Model|int|string|iterable ...$records): Testable {
            $test = TestedDataTable::testable($this);

            $shown = TestedDataTable::shownKeys($test, $key);

            foreach (TestedDataTable::keys($records) as $record) {
                PHPUnit::assertContains($record, $shown, "Data table [{$key}] doesn't list the record [{$record}] on its current page.");
            }

            return $test;
        };
    }

    public function assertDataTableDoesntSee(): Closure
    {
        return function (string $key, Model|int|string|iterable ...$records): Testable {
            $test = TestedDataTable::testable($this);

            $shown = TestedDataTable::shownKeys($test, $key);

            foreach (TestedDataTable::keys($records) as $record) {
                PHPUnit::assertNotContains($record, $shown, "Data table [{$key}] lists the record [{$record}] on its current page.");
            }

            return $test;
        };
    }

    public function assertDataTableCount(): Closure
    {
        return function (string $key, int $count): Testable {
            $test = TestedDataTable::testable($this);

            [$builder, $state] = TestedDataTable::table($test, $key);
            $rows = $builder->paginate($state);
            $total = match (true) {
                $rows instanceof LengthAwarePaginator => $rows->total(),
                // simplePagination() doesn't count the rows itself.
                $rows instanceof Paginator => $builder->apply($state)->toBase()->getCountForPagination(),
                default => count($rows),
            };

            PHPUnit::assertSame($count, $total, "Data table [{$key}] lists {$total} records, not {$count}.");

            return $test;
        };
    }

    public function assertDataTableActionVisible(): Closure
    {
        return function (string $key, string $action, Model|int|string $record): Testable {
            $test = TestedDataTable::testable($this);

            PHPUnit::assertTrue(TestedDataTable::actionShows($test, $key, $action, $record), "Data table [{$key}] doesn't show the action [{$action}] on that record.");

            return $test;
        };
    }

    public function assertDataTableActionHidden(): Closure
    {
        return function (string $key, string $action, Model|int|string $record): Testable {
            $test = TestedDataTable::testable($this);

            PHPUnit::assertFalse(TestedDataTable::actionShows($test, $key, $action, $record), "Data table [{$key}] shows the action [{$action}] on that record.");

            return $test;
        };
    }

    /**
     * Changes an editable cell as the browser does: a refused change leaves its reason for assertDataTableCellRefused().
     */
    public function editDataTableCell(): Closure
    {
        return function (string $key, string $column, Model|int|string $record, mixed $value): Testable {
            $test = TestedDataTable::testable($this);

            return $test->call('updateDataTableCell', $key, $column, $record instanceof Model ? $record->getKey() : $record, $value);
        };
    }

    /**
     * The cell refused the last change: a value the column doesn't accept, its rules() or authorize(). With
     * $message, for that reason.
     */
    public function assertDataTableCellRefused(): Closure
    {
        return function (string $key, string $column, Model|int|string $record, ?string $message = null): Testable {
            $test = TestedDataTable::testable($this);
            [$editable, $row] = TestedDataTable::editableCell($test, $key, $column, $record);
            $error = $test->instance()->getErrorBag()->first((string) $editable->getCellKey($row));

            PHPUnit::assertNotSame('', $error, "Data table [{$key}] didn't refuse the change of [{$column}] on that record.");

            if ($message !== null) {
                PHPUnit::assertSame($message, $error);
            }

            return $test;
        };
    }

    /**
     * Whether the user can change the cell at all: editable() on that row. authorize() is checked per value, on
     * the change itself.
     */
    public function assertDataTableCellEditable(): Closure
    {
        return function (string $key, string $column, Model|int|string $record): Testable {
            $test = TestedDataTable::testable($this);
            [$editable, $row] = TestedDataTable::editableCell($test, $key, $column, $record);

            PHPUnit::assertTrue($editable->isEditable($row), "Data table [{$key}] doesn't let [{$column}] be changed on that record.");

            return $test;
        };
    }

    public function assertDataTableCellReadonly(): Closure
    {
        return function (string $key, string $column, Model|int|string $record): Testable {
            $test = TestedDataTable::testable($this);
            [$editable, $row] = TestedDataTable::editableCell($test, $key, $column, $record);

            PHPUnit::assertFalse($editable->isEditable($row), "Data table [{$key}] lets [{$column}] be changed on that record.");

            return $test;
        };
    }
}
