<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\CodeColumn;
use Datalogix\DataTable\Columns\JsonColumn;
use Datalogix\DataTable\Columns\KbdColumn;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Contracts\Support\Htmlable;

uses(TestCase::class, RendersTallKitStubs::class);

test('a json column shows its data through tallkit and exports it as json', function () {
    $column = JsonColumn::make('payload');

    expect($column->getData(['a' => 1]))->toBe(['a' => 1])
        ->and($column->getData('{"a":1}'))->toBe('{"a":1}')
        ->and($column->getData([]))->toBeNull()
        ->and($column->getData(null))->toBeNull()
        ->and($column->exportValue(['payload' => ['name' => 'Ação', 'url' => 'https://x.test/a']]))->toBe('{"name":"Ação","url":"https://x.test/a"}')
        ->and($column->exportValue(['payload' => collect(['a' => 1])]))->toBe('{"a":1}')
        ->and($column->exportValue(['payload' => '{"a":1}']))->toBe('{"a":1}');

    $this->assertStringContainsString('<tk:pretty-print-json data="{&quot;a&quot;:1}" />', $column->build(['payload' => '{"a":1}']));
    expect(trim($column->build(['payload' => null])))->toBe('');
});

test('a code column frames the code, cut to three lines by default', function () {
    $column = CodeColumn::make('query');

    expect([$column->getLanguage(), $column->getMaxLines(), $column->isHighlighted()])->toBe([null, 3, true]);

    $column->language('sql')->maxLines(0)->highlight(false);

    expect([$column->getLanguage(), $column->getMaxLines(), $column->isHighlighted()])->toBe(['sql', 1, false])
        ->and($column->maxLines(null)->getMaxLines())->toBeNull();

    $html = CodeColumn::make('query')->language('sql')->build(['query' => 'select 1']);

    $this->assertStringContainsString('<tk:code code="select 1" language="sql" highlight="highlight" />', $html);
    expect(trim($column->build(['query' => ''])))->toBe('');
});

test('a code column cuts a longer block, the whole code in the tooltip', function () {
    $code = "select *\nfrom posts\nwhere id = 1\n  and active = 1\n\tor draft = 1";
    $column = CodeColumn::make('query')->maxLines(2);

    expect($column->getShownCode($code))->toBe("select *\nfrom posts …")
        ->and($column->getTooltip($code, []))->toBe("select *\nfrom posts\nwhere id = 1\n\u{00A0}\u{00A0}and active = 1\n\u{00A0}\u{00A0}\u{00A0}\u{00A0}or draft = 1")
        ->and($column->getShownCode("select 1\nfrom posts"))->toBe("select 1\nfrom posts")
        ->and($column->getTooltip("select 1\nfrom posts", []))->toBeNull()
        ->and($column->getShownCode(null))->toBe('')
        ->and(CodeColumn::make('query')->maxLines(null)->getShownCode($code))->toBe($code)
        ->and(CodeColumn::make('query')->maxLines(null)->getTooltip($code, []))->toBeNull()
        ->and($column->tooltip('Query')->getTooltip($code, []))->toBe('Query')
        ->and((string) CodeColumn::make('query')->maxLines(2)->getCellAttributesBag(['query' => $code])->get('container:data-tallkit-tooltip'))->toContain('where id = 1');
});

test('a kbd column shows its text in a key box, or a shortcut', function () {
    $column = KbdColumn::make('key');

    expect([$column->isShortcut(), $column->getSize()])->toBe([false, 'sm']);

    $this->assertStringContainsString('<tk:kbd size="sm">Esc</tk:kbd>', $column->build(['key' => 'Esc']));

    $column->shortcut()->size('md');

    expect([$column->isShortcut(), $column->getSize()])->toBe([true, 'md']);
    $this->assertStringContainsString('<tk:kbd shortcut="mod.k" size="md" />', $column->build(['key' => 'mod.k']));
    expect(trim($column->build(['key' => null])))->toBe('');
});

test('a code column shows a formatted value that is only htmlable', function () {
    $value = new class implements Htmlable
    {
        public function toHtml(): string
        {
            return "select 1\nfrom posts";
        }
    };

    expect(CodeColumn::make('query')->getShownCode($value))->toBe("select 1\nfrom posts");
});
