<?php

namespace Datalogix\DataTable\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

class ColumnType
{
    /**
     * @var array<string, string>
     */
    protected static array $types = [];

    /**
     * The column's type in the database, as its driver names it ("integer", "int4", "varchar", "uuid"...), or null
     * when it can't be read (a JSON path, an alias, no such column). Only a type that was read is remembered, for
     * the process and for an hour in the app's cache, so a request doesn't ask the schema again (a migration
     * that changes the type shows within the hour, or after `php artisan cache:clear`): a lookup that failed is
     * tried again next time.
     */
    public static function of(Builder $query, string $column): ?string
    {
        if (Str::contains($column, ['->', '(', ' '])) {
            return null;
        }

        $model = $query->getModel();
        $connection = $model->getConnection();
        $table = Str::contains($column, '.') ? Str::beforeLast($column, '.') : $model->getTable();
        $name = Str::afterLast($column, '.');
        // The database too: tenants may share a connection's name, each with a database of its own.
        $key = $connection->getName().'|'.$connection->getDatabaseName().'|'.$connection->getTablePrefix().$table.'|'.$name;

        if (isset(static::$types[$key])) {
            return static::$types[$key];
        }

        $cacheKey = 'datatable.column_type.'.sha1($key);

        if (is_string($type = Cache::get($cacheKey))) {
            return static::$types[$key] = $type;
        }

        try {
            $type = strtolower($connection->getSchemaBuilder()->getColumnType($table, $name));
        } catch (Throwable) {
            return null;
        }

        Cache::put($cacheKey, $type, now()->addHour());

        return static::$types[$key] = $type;
    }

    /**
     * What kind of value the column holds: integer, decimal, boolean, uuid, date (a date, with or without a time),
     * time or text; null for a type not known to be one of them (jsonb, inet, an enum of Postgres, SQL Server's
     * xml...), which only a comparison as text can't fail on.
     */
    public static function category(?string $type): ?string
    {
        return match (true) {
            $type === null => null,
            in_array($type, ['int', 'integer', 'bigint', 'smallint', 'mediumint', 'tinyint', 'int2', 'int4', 'int8', 'serial', 'bigserial', 'smallserial', 'year'], true) => 'integer',
            in_array($type, ['decimal', 'numeric', 'float', 'double', 'real', 'double precision', 'float4', 'float8', 'money', 'smallmoney'], true) => 'decimal',
            in_array($type, ['bool', 'boolean', 'bit'], true) => 'boolean',
            in_array($type, ['uuid', 'uniqueidentifier'], true) => 'uuid',
            in_array($type, ['date', 'datetime', 'datetime2', 'smalldatetime', 'datetimeoffset', 'timestamp', 'timestamptz'], true) => 'date',
            in_array($type, ['time', 'timetz'], true) => 'time',
            in_array($type, ['varchar', 'char', 'bpchar', 'character varying', 'character', 'text', 'citext', 'name', 'nvarchar', 'nchar', 'string', 'tinytext', 'mediumtext', 'longtext', 'enum', 'set'], true) => 'text',
            default => null,
        };
    }
}
