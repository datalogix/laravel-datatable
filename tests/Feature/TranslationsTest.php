<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\TestCase;
use Symfony\Component\Finder\Finder;

class TranslationsTest extends TestCase
{
    public function test_every_literal_translation_key_has_a_pt_br_entry(): void
    {
        $translations = json_decode((string) file_get_contents(__DIR__.'/../../resources/lang/pt_BR.json'), true, flags: JSON_THROW_ON_ERROR);
        $files = Finder::create()->files()->in([__DIR__.'/../../src', __DIR__.'/../../resources/views'])->name('*.php');
        $missing = [];

        // Only literal keys: labels handed to tk: components or to __($variable) can't be found this way.
        foreach ($files as $file) {
            preg_match_all(
                "/\b(?:__|trans_choice)\(\s*(?:'((?:[^'\\\\]|\\\\.)*)'|\"((?:[^\"\\\\$]|\\\\.)*)\")/",
                $file->getContents(),
                $matches,
                PREG_SET_ORDER,
            );

            foreach ($matches as $match) {
                $key = ($match[2] ?? '') !== '' ? stripcslashes($match[2]) : str_replace(["\\'", '\\\\'], ["'", '\\'], $match[1]);

                if (! array_key_exists($key, $translations)) {
                    $missing[] = "{$key} ({$file->getRelativePathname()})";
                }
            }
        }

        $this->assertSame([], $missing);
    }
}
