<?php

namespace Datalogix\DataTable\Support;

use Illuminate\Support\Facades\Vite;
use Illuminate\Support\HtmlString;

/**
 * The data table's Alpine component (resources/js/datatable.js), which datatable.blade.php puts in the page once,
 * inline through Livewire's @assets: nothing for the app to build or publish.
 *
 * @internal Used by the package's views.
 */
class DataTableScript
{
    private static ?string $contents = null;

    public static function path(): string
    {
        return dirname(__DIR__, 2).'/resources/js/datatable.js';
    }

    public static function contents(): string
    {
        return self::$contents ??= (string) file_get_contents(self::path());
    }

    /**
     * The <script> tag, with the app's CSP nonce (Vite::useCspNonce()) when it has one: a strict Content Security
     * Policy blocks an inline script without it.
     */
    public static function tag(): HtmlString
    {
        $nonce = Vite::cspNonce();

        return new HtmlString('<script'.($nonce ? ' nonce="'.e($nonce).'"' : '').">\n".self::contents().'</script>');
    }
}
