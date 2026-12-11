<?php

namespace Datalogix\DataTable\Import;

use Illuminate\Support\Str;

/**
 * Matches the columns of a file's header to the fields of a table's import: which headers it offers, the field
 * guessed for each, and what's wrong with the mapping the user made. The mapping is by the column's position in
 * the header (see InteractsWithDataTableImport::$dataTableImportMapping).
 */
class ImportHeaderMapper
{
    public function __construct(protected ImportConfiguration $config) {}

    /**
     * What makes $header unfit to be imported, said for the user: empty, a column without a name, or two columns
     * by one name (rows are read by header name, so they can't both be read). Null when it is fine.
     *
     * @param  array<int, mixed>  $header
     */
    public static function headerProblem(array $header, string $format): ?string
    {
        if (array_filter($header, static fn (mixed $name): bool => trim((string) $name) !== '') === []) {
            return __('The file could not be read as a valid :format file.', ['format' => strtoupper($format)]);
        }

        if (in_array('', array_map(static fn (mixed $name): string => trim((string) $name), $header), true)) {
            return __('Every column of the file needs a name in its first row.');
        }

        $duplicates = array_unique(array_diff_assoc($header, array_unique($header)));

        return $duplicates === [] ? null : __('The file has more than one column named :name.', ['name' => implode(', ', $duplicates)]);
    }

    /**
     * The headers offered for mapping: the primary key's left out, unless the import matches records by it.
     *
     * @param  array<int, string>  $headers
     * @return array<int, string>
     */
    public function importableHeader(array $headers): array
    {
        $primaryKey = $this->config->getPrimaryKey();

        if ($primaryKey === null || $this->config->isUpsertByPrimaryKey()) {
            return $headers;
        }

        $normalizedPrimaryKey = static::normalize($primaryKey);

        return array_values(array_filter($headers, static fn (string $header): bool => static::normalize($header) !== $normalizedPrimaryKey));
    }

    /**
     * The field guessed for each header, by position: one named like the header, by its name or its label, as is
     * or translated (as the export writes its header). '' when none is.
     *
     * @param  array<int, string>  $headers
     * @return array<int, string>
     */
    public function guess(array $headers): array
    {
        $fieldsByNormalizedName = [];

        foreach ($this->config->getFields() as $field) {
            foreach ([$field->getName(), __($field->getName()), $field->getLabel(), __($field->getLabel())] as $name) {
                $fieldsByNormalizedName[static::normalize($name)] ??= $field->getName();
            }
        }

        $mapping = [];

        foreach ($headers as $position => $header) {
            $mapping[$position] = $fieldsByNormalizedName[static::normalize($header)] ?? '';
        }

        return $mapping;
    }

    /**
     * $mapping by header name, which is what the import reads rows by. Keys that are header names already are
     * kept as such.
     *
     * @param  array<int|string, mixed>  $mapping
     * @param  array<int, string>  $header
     * @return array<string, string>
     */
    public static function byHeader(array $mapping, array $header): array
    {
        $byHeader = [];

        foreach ($mapping as $key => $field) {
            $name = is_int($key) && array_key_exists($key, $header) ? $header[$key] : (string) $key;
            $byHeader[$name] = is_string($field) ? $field : '';
        }

        return $byHeader;
    }

    /**
     * The error of each select (by its model) that $mapping fails on. $requireOne, when it's about to run: at
     * least one column matched, and one to each required field.
     *
     * @param  array<int|string, mixed>  $mapping
     * @param  array<int, string>  $header
     * @return array<string, string>
     */
    public function errors(array $mapping, array $header, bool $requireOne): array
    {
        $columnMapping = new ColumnMapping(static::byHeader($mapping, $header), array_keys($this->config->getFields()));

        if ($requireOne && $columnMapping->mappedFields() === []) {
            return ['dataTableImportMapping' => __('Match at least one file column to a field.')];
        }

        $unmatched = $requireOne ? array_diff_key($this->config->getRequiredFields(), array_flip($columnMapping->mappedFields())) : [];

        if ($unmatched !== []) {
            return ['dataTableImportMapping' => __('Match a file column to each required field: :fields.', [
                'fields' => implode(', ', array_map(static fn (ImportField $field): string => __($field->getLabel()), $unmatched)),
            ])];
        }

        $duplicates = $columnMapping->duplicateTargets();
        $messages = [];

        foreach ($mapping as $position => $field) {
            if (in_array($field, $duplicates, true)) {
                $messages["dataTableImportMapping.{$position}"] = __('This field is already matched to another file column.');
            }
        }

        return $messages;
    }

    public static function normalize(string $value): string
    {
        return Str::of($value)->ascii()->lower()->replace(['_', '-', '.'], ' ')->squish()->replace(' ', '')->value();
    }
}
