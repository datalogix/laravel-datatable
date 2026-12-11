<?php

namespace Datalogix\DataTable\Import;

use Closure;
use Datalogix\DataTable\Support\Label;

/**
 * @phpstan-consistent-constructor
 */
class ImportField
{
    protected bool $required = false;

    protected array $rules = [];

    protected ?Closure $caster = null;

    protected ?Closure $columnCaster = null;

    protected ?string $label = null;

    protected function __construct(protected string $name) {}

    public static function make(string $name): static
    {
        return new static($name);
    }

    public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function required(bool $required = true): static
    {
        $this->required = $required;

        return $this;
    }

    public function rules(array $rules): static
    {
        $this->rules = $rules;

        return $this;
    }

    public function castUsing(Closure $caster): static
    {
        $this->caster = $caster;

        return $this;
    }

    /**
     * How the column the field comes from reads a value back (see ImportConfiguration); castUsing() replaces it.
     *
     * @internal
     */
    public function castFromColumn(?Closure $caster): static
    {
        $this->columnCaster = $caster;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function hasLabel(): bool
    {
        return $this->label !== null;
    }

    public function getLabel(): string
    {
        return $this->label ?? Label::fromName($this->name);
    }

    public function isRequired(): bool
    {
        return $this->required;
    }

    public function getValidationRules(): array
    {
        return [
            $this->required ? 'required' : 'nullable',
            ...$this->rules,
        ];
    }

    public function cast(mixed $rawValue): mixed
    {
        if ($this->caster instanceof Closure) {
            return ($this->caster)($rawValue);
        }

        $value = $rawValue === '' ? null : $rawValue;

        return $value !== null && $this->columnCaster instanceof Closure ? ($this->columnCaster)($value) : $value;
    }
}
