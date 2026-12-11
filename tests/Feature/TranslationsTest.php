<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\TestCase;
use Symfony\Component\Finder\Finder;

uses(TestCase::class);

test('every literal translation key has a pt br entry', function () {
    $translations = json_decode((string) file_get_contents(__DIR__.'/../../resources/lang/pt_BR.json'), true, flags: JSON_THROW_ON_ERROR);
    $files = Finder::create()->files()->in([__DIR__.'/../../src', __DIR__.'/../../resources/views'])->name('*.php');
    $missing = [];

    // Only literal keys: __($variable) can't be found this way, and labels handed to tk: components are checked below.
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

    expect($missing)->toBe([]);
});

test('every literal label of a tk tag has a pt br entry', function () {
    $translations = json_decode((string) file_get_contents(__DIR__.'/../../resources/lang/pt_BR.json'), true, flags: JSON_THROW_ON_ERROR);
    $missing = [];

    foreach (Finder::create()->files()->in(__DIR__.'/../../resources/views')->name('*.blade.php') as $file) {
        preg_match_all('/<tk:[^>]*>/s', $file->getContents(), $tags);

        foreach ($tags[0] as $tag) {
            // tallkit translates these attributes itself; bound (:label) or echoed ({{ }}) ones are someone else's.
            preg_match_all('/(?<![\w:-])(?:label|tooltip|title|placeholder)="([^"{}$]+)"/', $tag, $matches);

            foreach ($matches[1] as $key) {
                if (! array_key_exists($key, $translations)) {
                    $missing[] = "{$key} ({$file->getRelativePathname()})";
                }
            }
        }
    }

    expect($missing)->toBe([]);
});
