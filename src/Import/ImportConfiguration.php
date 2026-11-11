<?php

namespace Datalogix\DataTable\Import;

use Closure;
use Datalogix\DataTable\Columns\Column;
use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Columns\NumberColumn;
use Datalogix\DataTable\Support\CsvDialect;
use Datalogix\DataTable\Support\RelationPath;

class ImportConfiguration
{
    protected int $chunkSize;

    protected array $fields = [];

    protected array $only = [];

    protected array $except = [];

    protected UpsertStrategy $strategy = UpsertStrategy::CreateOnly;

    protected array $upsertKeys = [];

    protected ?array $upsertColumns = null;

    protected bool $fastUpsert = false;

    protected ?Closure $authorizeUsing = null;

    protected array $mountState = [];

    protected ?Closure $primaryKeyResolver = null;

    protected ?Closure $modelResolver = null;

    protected array|Closure $columns;

    /** @var array<string, ImportField> */
    protected array $columnFields = [];

    protected ?Closure $fillUsing = null;

    protected bool $atomic = false;

    protected ?int $asyncThreshold = null;

    /**
     * @param  array<int, Column>|Closure(): array<int, Column>  $columns  A closure is read each time the fields are, so
     *                                                                     columns added after importable() still become fields.
     */
    public function __construct(array|Closure $columns = [], ?Closure $primaryKeyResolver = null, ?Closure $modelResolver = null)
    {
        $this->chunkSize = max(1, (int) config('datatable.import.chunk_size', 200));
        $this->primaryKeyResolver = $primaryKeyResolver;
        $this->modelResolver = $modelResolver;
        $this->columns = $columns;
    }

    public function chunkSize(int $chunkSize): static
    {
        $this->chunkSize = max(1, $chunkSize);

        return $this;
    }

    public function field(string $name, ?Closure $callback = null): static
    {
        $field = $this->fields[$name] ?? ImportField::make($name);

        if ($callback) {
            $callback($field);
        }

        $this->fields[$name] = $field;

        return $this;
    }

    public function only(array $fields): static
    {
        $this->only = $fields;

        return $this;
    }

    public function except(array $fields): static
    {
        $this->except = $fields;

        return $this;
    }

    public function upsert(array $uniqueBy, ?array $updateColumns = null, bool $fast = false): static
    {
        $this->strategy = UpsertStrategy::Upsert;
        $this->upsertKeys = $uniqueBy;
        $this->upsertColumns = $updateColumns;
        $this->fastUpsert = $fast;

        return $this;
    }

    /**
     * Adds or changes attributes on every validated row right before it is saved, e.g.
     * `fn (array $row) => [...$row, 'team_id' => auth()->user()->team_id]`: rows are written through the
     * model, so the scope of the table's own query() is never applied to them on its own.
     */
    public function fillUsing(Closure $callback): static
    {
        $this->fillUsing = $callback;

        return $this;
    }

    public function fill(array $row): array
    {
        return $this->fillUsing ? ($this->fillUsing)($row) : $row;
    }

    /**
     * All or nothing: if any row fails, every row is rolled back. The whole file is still read, so the
     * error report lists every failing row at once instead of stopping at the first.
     */
    public function atomic(bool $atomic = true): static
    {
        $this->atomic = $atomic;

        return $this;
    }

    public function isAtomic(): bool
    {
        return $this->atomic;
    }

    /**
     * Queues a file of $thresholdRows rows or more, and imports a smaller one right away, in the request, the
     * way ExportConfiguration::async() does for exports. Without it, every import runs in the request: like an
     * export, nothing waits on a queue worker the app may not run.
     */
    public function async(int $thresholdRows): static
    {
        $this->asyncThreshold = max(1, $thresholdRows);

        return $this;
    }

    public function asyncThreshold(): ?int
    {
        return $this->asyncThreshold;
    }

    public function authorize(Closure $callback): static
    {
        $this->authorizeUsing = $callback;

        return $this;
    }

    public function withMountState(array $properties): static
    {
        $this->mountState = $properties;

        return $this;
    }

    public function getChunkSize(): int
    {
        return $this->chunkSize;
    }

    public function fields(): array
    {
        // The primary key is only a field when rows are matched by it: then it says which record a row updates.
        $primaryKey = $this->upsertsByPrimaryKey() ? null : $this->primaryKey();

        return array_filter(
            $this->allFields(),
            fn (ImportField $field): bool => $field->name() !== $primaryKey
                && ($this->only === [] || in_array($field->name(), $this->only, true))
                && ! in_array($field->name(), $this->except, true),
        );
    }

    public function primaryKey(): ?string
    {
        return $this->primaryKeyResolver ? ($this->primaryKeyResolver)() : null;
    }

    /**
     * Whether rows are matched to records by the primary key (upsert(uniqueBy: ['id'])): a file exported from
     * the table, edited and imported back updates the records it came from.
     */
    public function upsertsByPrimaryKey(): bool
    {
        $primaryKey = $this->primaryKey();

        return $this->strategy === UpsertStrategy::Upsert && $primaryKey !== null && in_array($primaryKey, $this->upsertKeys, true);
    }

    public function findField(string $name): ?ImportField
    {
        return $this->allFields()[$name] ?? null;
    }

    /**
     * Every column as a field, in column order, then the fields registered with field() that no column
     * has. A field() customizing a column keeps that column's label unless it sets its own.
     *
     * A column read through a relation ("author.name", a RelationColumn on "tags") or any other dotted name (a
     * JSON "meta.color", a joined "users.email") is left out unless field() names it: saving a row only writes
     * the model's own attributes by their plain name, so its value would be dropped or fail the save. Declared
     * with field(), it is the developer's to handle, in fillUsing() typically.
     *
     * @return array<string, ImportField>
     */
    protected function allFields(): array
    {
        $fields = [];
        $columns = $this->columns instanceof Closure ? ($this->columns)() : $this->columns;
        $model = $this->modelResolver ? ($this->modelResolver)() : null;

        foreach ($columns as $column) {
            $name = $column->name();

            if (! isset($this->fields[$name]) && (str_contains($name, '.') || ($model !== null && RelationPath::relationPrefix($model, $name) !== null))) {
                continue;
            }

            $field = $this->fields[$name] ?? ($this->columnFields[$name] ??= ImportField::make($name));

            if (! $field->hasLabel()) {
                $field->label($column->getLabel());
            }

            $field->castFromColumn(self::columnCaster($column));

            $fields[$name] = $field;
        }

        $fields += $this->fields;

        if ($this->upsertsByPrimaryKey() && ! isset($fields[$primaryKey = $this->primaryKey()])) {
            $fields[$primaryKey] = $this->columnFields[$primaryKey] ??= ImportField::make($primaryKey);
        }

        return $fields;
    }

    /**
     * How a value of the column's own export is read back: a date-time in the display timezone goes back to the
     * app's, a decimal comma (a CSV for Excel in pt_BR) becomes a point.
     */
    protected static function columnCaster(Column $column): ?Closure
    {
        return match (true) {
            $column instanceof DateColumn => $column->importValue(...),
            $column instanceof NumberColumn => CsvDialect::normalizeDecimal(...),
            default => null,
        };
    }

    public function strategy(): UpsertStrategy
    {
        return $this->strategy;
    }

    public function upsertKeys(): array
    {
        return $this->upsertKeys;
    }

    public function upsertColumns(): ?array
    {
        return $this->upsertColumns;
    }

    public function isFastUpsert(): bool
    {
        return $this->fastUpsert;
    }

    public function mountStateProperties(): array
    {
        return $this->mountState;
    }

    public function authorized(mixed ...$arguments): bool
    {
        if ($this->authorizeUsing === null) {
            return true;
        }

        return (bool) ($this->authorizeUsing)(...$arguments);
    }
}
