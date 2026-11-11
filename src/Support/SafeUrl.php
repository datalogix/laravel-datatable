<?php

namespace Datalogix\DataTable\Support;

class SafeUrl
{
    protected const ALLOWED_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    /**
     * Blade's escaping stops a value from breaking out of an href, not a `javascript:` URL from running
     * once clicked. Relative URLs pass through; absolute ones only with a scheme in ALLOWED_SCHEMES.
     */
    public static function sanitize(mixed $url): ?string
    {
        if (! is_string($url) || trim($url) === '') {
            return null;
        }

        // Browsers drop control characters and whitespace while reading a scheme, so "java\tscript:" still runs.
        $normalized = preg_replace('/[\x00-\x20\x7F]+/', '', $url);

        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $normalized, $matches) !== 1) {
            return $url;
        }

        return in_array(strtolower($matches[1]), static::ALLOWED_SCHEMES, true) ? $url : null;
    }
}
