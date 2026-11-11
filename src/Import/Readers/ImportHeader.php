<?php

namespace Datalogix\DataTable\Import\Readers;

class ImportHeader
{
    /**
     * @param  array<int, string>  $header
     * @return array<int, string>
     */
    public static function withoutTrailingBlanks(array $header): array
    {
        while ($header !== [] && trim((string) end($header)) === '') {
            array_pop($header);
        }

        return array_values($header);
    }
}
