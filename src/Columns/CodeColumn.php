<?php

namespace Datalogix\DataTable\Columns;

use Illuminate\Contracts\Support\Htmlable;

/**
 * A framed block of code (tallkit's tk:code), highlighted by Highlight.js and cut to a few lines, the whole code in
 * the cell's tooltip: a query, a snippet, a log line.
 */
class CodeColumn extends Column
{
    protected ?string $language = null;

    protected ?int $maxLines = 3;

    protected bool $highlight = true;

    protected function defaultView(): ?string
    {
        return $this->resolveView();
    }

    /**
     * The language for Highlight.js ('sql', 'php', 'json'...); null detects it.
     */
    public function language(?string $language): static
    {
        $this->language = $language;

        return $this;
    }

    public function getLanguage(): ?string
    {
        return $this->language;
    }

    /**
     * Cuts a longer block to this many lines (3 by default), ending in "…", the whole code in the cell's tooltip;
     * null shows it all.
     */
    public function maxLines(?int $lines): static
    {
        $this->maxLines = $lines === null ? null : max(1, $lines);

        return $this;
    }

    public function getMaxLines(): ?int
    {
        return $this->maxLines;
    }

    /**
     * False shows plain text, without loading Highlight.js.
     */
    public function highlight(bool $highlight = true): static
    {
        $this->highlight = $highlight;

        return $this;
    }

    public function isHighlighted(): bool
    {
        return $this->highlight;
    }

    /**
     * The code the cell shows: its first maxLines() lines, the last one ending in "…" when there are more.
     *
     * @internal Used by the package's views.
     */
    public function getShownCode(mixed $value): string
    {
        $lines = $this->getLines($value);

        if ($this->maxLines === null || count($lines) <= $this->maxLines) {
            return implode("\n", $lines);
        }

        $shown = array_slice($lines, 0, $this->maxLines);
        $shown[] = array_pop($shown).' …';

        return implode("\n", $shown);
    }

    /**
     * A tooltip() of the column's own, else the whole code when the cell cuts it, its indentation kept (the tooltip
     * folds spaces, not non-breaking ones).
     */
    public function getTooltip(mixed $value, mixed $row): ?string
    {
        $tooltip = parent::getTooltip($value, $row);
        $lines = $this->getLines($value);

        if ($tooltip !== null || $this->maxLines === null || count($lines) <= $this->maxLines) {
            return $tooltip;
        }

        return implode("\n", array_map(
            fn (string $line) => (string) preg_replace_callback(
                '/^[ \t]+/',
                fn (array $indent) => str_repeat("\u{00A0}", strlen(str_replace("\t", '    ', $indent[0]))),
                $line,
            ),
            $lines,
        ));
    }

    /**
     * @return list<string>
     */
    protected function getLines(mixed $value): array
    {
        $code = $this->displayValue($value);
        $code = $code instanceof Htmlable ? $code->toHtml() : $code;

        return $code === '' ? [] : (preg_split('/\R/', $code) ?: []);
    }
}
