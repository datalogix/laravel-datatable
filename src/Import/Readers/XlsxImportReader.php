<?php

namespace Datalogix\DataTable\Import\Readers;

use Datalogix\DataTable\Support\OptionalDependency;
use DateInterval;
use DateTimeInterface;
use Generator;
use LogicException;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

class XlsxImportReader implements ImportReader
{
    public function __construct(protected string $path)
    {
        static::assertSupported();
    }

    public static function isSupported(): bool
    {
        return OptionalDependency::isAvailable(XlsxReader::class);
    }

    public static function assertSupported(): void
    {
        OptionalDependency::require(XlsxReader::class, 'openspout/openspout', 'import DataTable data from XLSX');
    }

    public function header(): array
    {
        $reader = new XlsxReader;
        $reader->open($this->path);

        try {
            $header = [];

            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $header = $row->toArray();

                    break;
                }

                break;
            }

            if ($header !== array_unique($header)) {
                $duplicates = array_unique(array_diff_assoc($header, array_unique($header)));

                throw new LogicException('The XLSX header row contains duplicate column names: '.implode(', ', $duplicates).'.');
            }

            return $header;
        } finally {
            $reader->close();
        }
    }

    /**
     * A date or time cell comes back as an object; turned into the same kind of string a CSV has, so
     * validation rules, castUsing() and the error report see one shape whatever the file type.
     */
    protected function plainValue(mixed $value): mixed
    {
        return match (true) {
            $value instanceof DateTimeInterface => $value->format($value->format('H:i:s') === '00:00:00' ? 'Y-m-d' : 'Y-m-d H:i:s'),
            $value instanceof DateInterval => $value->format('%H:%I:%S'),
            default => $value,
        };
    }

    public function chunks(int $size): Generator
    {
        $reader = new XlsxReader;
        $reader->open($this->path);

        try {
            $header = null;
            $chunk = [];

            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $values = $row->toArray();

                    if ($header === null) {
                        $header = $values;

                        continue;
                    }

                    $values = array_map($this->plainValue(...), array_pad(array_slice($values, 0, count($header)), count($header), null));
                    $chunk[] = array_combine($header, $values);

                    if (count($chunk) >= $size) {
                        yield $chunk;
                        $chunk = [];
                    }
                }

                break;
            }

            if ($chunk !== []) {
                yield $chunk;
            }
        } finally {
            $reader->close();
        }
    }
}
