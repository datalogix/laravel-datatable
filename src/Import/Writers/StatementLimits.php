<?php

namespace Datalogix\DataTable\Import\Writers;

use Illuminate\Database\Connection;

/**
 * How many rows one statement can carry: each value is a bound parameter, and every database caps how many one
 * statement takes (SQL Server 2100, and 1000 rows to an insert; SQLite 32766, or 999 before 3.32).
 */
class StatementLimits
{
    /**
     * @return int<1, max>
     */
    public static function rowsPerStatement(Connection $connection, int $parametersPerRow): int
    {
        [$parameters, $rows] = match ($connection->getDriverName()) {
            'sqlsrv' => [2000, 1000],
            'pgsql', 'mysql', 'mariadb' => [65000, PHP_INT_MAX],
            default => [999, PHP_INT_MAX],
        };

        return max(1, min($rows, intdiv($parameters, max(1, $parametersPerRow))));
    }
}
