<?php

namespace Datalogix\DataTable\Concerns;

use Closure;
use InvalidArgumentException;

/**
 * color() for the columns showing their value as text (TextColumn, NumberColumn, DateColumn).
 */
trait InteractsWithTextColor
{
    /**
     * The text classes of each color name, in light and dark mode: literal strings, for Tailwind's @source.
     *
     * @var array<string, string>
     */
    protected const TEXT_COLORS = [
        'red' => 'text-red-600 dark:text-red-400',
        'orange' => 'text-orange-600 dark:text-orange-400',
        'amber' => 'text-amber-600 dark:text-amber-400',
        'yellow' => 'text-yellow-600 dark:text-yellow-400',
        'lime' => 'text-lime-600 dark:text-lime-400',
        'green' => 'text-green-600 dark:text-green-400',
        'emerald' => 'text-emerald-600 dark:text-emerald-400',
        'teal' => 'text-teal-600 dark:text-teal-400',
        'cyan' => 'text-cyan-600 dark:text-cyan-400',
        'sky' => 'text-sky-600 dark:text-sky-400',
        'blue' => 'text-blue-600 dark:text-blue-400',
        'indigo' => 'text-indigo-600 dark:text-indigo-400',
        'violet' => 'text-violet-600 dark:text-violet-400',
        'purple' => 'text-purple-600 dark:text-purple-400',
        'fuchsia' => 'text-fuchsia-600 dark:text-fuchsia-400',
        'pink' => 'text-pink-600 dark:text-pink-400',
        'rose' => 'text-rose-600 dark:text-rose-400',
        'slate' => 'text-slate-600 dark:text-slate-400',
        'gray' => 'text-gray-600 dark:text-gray-400',
        'zinc' => 'text-zinc-600 dark:text-zinc-400',
        'stone' => 'text-stone-600 dark:text-stone-400',
    ];

    protected string|Closure|null $color = null;

    /**
     * The value's color: a color name ('red', 'amber', 'green'...), or a closure getting the value and the row
     * and giving one (null leaves the value as it is).
     */
    public function color(string|Closure|null $color): static
    {
        if (is_string($color)) {
            static::assertTextColor($color);
        }

        $this->color = $color;

        return $this;
    }

    public function getColor(mixed $value, mixed $row): ?string
    {
        $color = $this->color instanceof Closure ? ($this->color)($value, $row) : $this->color;

        if (blank($color)) {
            return null;
        }

        static::assertTextColor($color = (string) $color);

        return $color;
    }

    protected function valueClasses(mixed $value, mixed $row): ?string
    {
        $color = $this->getColor($value, $row);

        return $color === null ? null : static::TEXT_COLORS[$color];
    }

    protected static function assertTextColor(string $color): void
    {
        if (! array_key_exists($color, static::TEXT_COLORS)) {
            throw new InvalidArgumentException("The column color [{$color}] must be one of: ".implode(', ', array_keys(static::TEXT_COLORS)).'.');
        }
    }
}
