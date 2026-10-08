<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Support\SafeUrl;
use PHPUnit\Framework\TestCase;

class SafeUrlTest extends TestCase
{
    public function test_it_returns_null_for_non_strings_and_blank_strings(): void
    {
        $this->assertNull(SafeUrl::sanitize(null));
        $this->assertNull(SafeUrl::sanitize(42));
        $this->assertNull(SafeUrl::sanitize(''));
        $this->assertNull(SafeUrl::sanitize('   '));
    }

    public function test_it_keeps_urls_with_an_allowed_scheme(): void
    {
        $this->assertSame('https://example.com', SafeUrl::sanitize('https://example.com'));
        $this->assertSame('http://example.com', SafeUrl::sanitize('http://example.com'));
        $this->assertSame('HTTPS://example.com', SafeUrl::sanitize('HTTPS://example.com'));
        $this->assertSame('mailto:bob@example.com', SafeUrl::sanitize('mailto:bob@example.com'));
        $this->assertSame('tel:+5511999999999', SafeUrl::sanitize('tel:+5511999999999'));
    }

    public function test_it_keeps_relative_urls(): void
    {
        $this->assertSame('/users/1', SafeUrl::sanitize('/users/1'));
        $this->assertSame('//cdn.example.com/a.png', SafeUrl::sanitize('//cdn.example.com/a.png'));
        $this->assertSame('users/1?tab=a:b', SafeUrl::sanitize('users/1?tab=a:b'));
        $this->assertSame('#section', SafeUrl::sanitize('#section'));
    }

    public function test_it_rejects_scripting_and_other_schemes(): void
    {
        $this->assertNull(SafeUrl::sanitize('javascript:alert(1)'));
        $this->assertNull(SafeUrl::sanitize('JavaScript:alert(1)'));
        $this->assertNull(SafeUrl::sanitize('vbscript:msgbox(1)'));
        $this->assertNull(SafeUrl::sanitize('data:text/html,<script>alert(1)</script>'));
        $this->assertNull(SafeUrl::sanitize('file:///etc/passwd'));
    }

    public function test_it_sees_through_whitespace_and_control_characters_hidden_in_the_scheme(): void
    {
        $this->assertNull(SafeUrl::sanitize(' javascript:alert(1)'));
        $this->assertNull(SafeUrl::sanitize("java\tscript:alert(1)"));
        $this->assertNull(SafeUrl::sanitize("java\nscript:alert(1)"));
        $this->assertNull(SafeUrl::sanitize("\x01javascript:alert(1)"));
    }
}
