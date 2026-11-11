<?php

namespace Datalogix\DataTable\Import;

/**
 * Where an import's files go on the import disk: the upload and its error report, both named after the import, so
 * datatable:prune-files can tell which job they belong to.
 */
class ImportFile
{
    public const DIRECTORY = 'datatable-imports';

    public static function errorReportPath(string $importId): string
    {
        return static::DIRECTORY.'/'.$importId.'-errors.csv';
    }
}
