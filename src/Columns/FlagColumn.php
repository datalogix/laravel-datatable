<?php

namespace Datalogix\DataTable\Columns;

use Datalogix\DataTable\Support\OptionalDependency;
use Locale;

use function Illuminate\Support\enum_value;

/**
 * A country's flag through tallkit's tk:flag, from its ISO 3166-1 alpha-2 code ("br", "US"), named after the
 * country in the app's language (with ext-intl; the code itself without it).
 */
class FlagColumn extends Column
{
    protected bool $circle = false;

    protected ?string $size = null;

    protected bool $withText = false;

    protected function defaultView(): ?string
    {
        return $this->resolveView();
    }

    public function circle(bool $circle = true): static
    {
        $this->circle = $circle;

        return $this;
    }

    public function isCircle(): bool
    {
        return $this->circle;
    }

    /**
     * xs, sm, md (the default), lg, xl, 2xl or 3xl.
     */
    public function size(?string $size): static
    {
        $this->size = $size;

        return $this;
    }

    public function getSize(): ?string
    {
        return $this->size;
    }

    /**
     * Shows the country's name next to the flag.
     */
    public function withText(bool $withText = true): static
    {
        $this->withText = $withText;

        return $this;
    }

    public function hasText(): bool
    {
        return $this->withText;
    }

    /**
     * The value as a two-letter country code, or null when it isn't one (tk:flag would render nothing).
     */
    public function getCountry(mixed $value): ?string
    {
        $value = enum_value($value);

        return is_string($value) && preg_match('/^[a-z]{2}$/i', trim($value)) ? strtolower(trim($value)) : null;
    }

    public function getCountryName(string $country): string
    {
        if (! OptionalDependency::isAvailable(Locale::class)) {
            return strtoupper($country);
        }

        $name = Locale::getDisplayRegion('-'.$country, app()->getLocale());

        return $name !== '' && strcasecmp($name, $country) !== 0 ? $name : strtoupper($country);
    }
}
