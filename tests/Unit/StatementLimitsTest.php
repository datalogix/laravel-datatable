<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Import\Writers\StatementLimits;
use Illuminate\Database\Connection;
use Mockery;

test('rows per statement keep under the parameters and rows each database takes', function (string $driver, int $parametersPerRow, int $expected) {
    $connection = Mockery::mock(Connection::class);
    $connection->shouldReceive('getDriverName')->andReturn($driver);

    expect(StatementLimits::rowsPerStatement($connection, $parametersPerRow))->toBe($expected);
})->with([
    'sql server' => ['sqlsrv', 11, 181],
    'sql server rows' => ['sqlsrv', 1, 1000],
    'postgres' => ['pgsql', 10, 6500],
    'mysql' => ['mysql', 13, 5000],
    'mariadb' => ['mariadb', 65000, 1],
    'sqlite' => ['sqlite', 4, 249],
    'more parameters than allowed' => ['sqlite', 5000, 1],
    'no parameters' => ['sqlite', 0, 999],
]);
