<?php

namespace Datalogix\DataTable\Tests\Support;

use Illuminate\Support\HtmlString;
use Illuminate\View\Component;

/**
 * Stand-in for every `<tk:...>` component while RendersTallKitStubs is in
 * use. It re-emits the tag with its attributes already evaluated, so a test
 * can assert on `name="star"` instead of the inert `:name="..."` source.
 */
class TallKitStub extends Component
{
    public function render()
    {
        return '';
    }

    /**
     * Returns HtmlString instead of a Blade string: the output contains
     * `<tk:...>` again, and compiling it would loop back into this stub.
     */
    public function resolveView()
    {
        return function (array $data) {
            $attributes = $data['attributes'];
            $tag = 'tk:'.$attributes->get('tk-tag');
            // Arrays and objects (a select's options...) have no HTML attribute form: left out.
            $attributes = $attributes->except('tk-tag')->filter(
                fn (mixed $value): bool => is_scalar($value) || $value === null || $value instanceof \Stringable,
            );
            $open = trim($tag.' '.$attributes->toHtml());
            $slot = trim((string) $data['slot']);

            return new HtmlString($slot === ''
                ? '<'.$open.' />'
                : '<'.$open.'>'.$slot.'</'.$tag.'>');
        };
    }
}
