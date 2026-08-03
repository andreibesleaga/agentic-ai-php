<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EnterpriseRiskAuditor\Unit;

use AgenticAi\Ch01\EnterpriseRiskAuditor\HtmlToMarkdown;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The offline stand-in for Firecrawl's renderer. Small enough to test
 * exhaustively, and worth testing exhaustively: the compliance stage matches
 * strings, so anything this renderer leaks or eats changes the audit result.
 */
final class HtmlToMarkdownTest extends TestCase
{
    private HtmlToMarkdown $renderer;

    protected function setUp(): void
    {
        $this->renderer = new HtmlToMarkdown();
    }

    #[Test]
    public function it_keeps_heading_levels(): void
    {
        $markdown = $this->renderer->convert('<h1>Title</h1><h2>Sub</h2><p>Body text.</p>');

        self::assertSame('# Title', explode("\n", $markdown)[0]);
        self::assertStringContainsString('## Sub', $markdown);
        self::assertStringContainsString('Body text.', $markdown);
    }

    #[Test]
    public function it_drops_scripts_styles_and_the_head(): void
    {
        $html = '<head><title>Ignored</title></head><body><style>p{color:red}</style>'
            . '<p>Kept.</p><script>console.log("MFA")</script></body>';

        $markdown = $this->renderer->convert($html);

        self::assertSame('Kept.', $markdown);
    }

    #[Test]
    public function it_drops_html_comments(): void
    {
        // The fixtures carry explanatory comments that name the very controls
        // the compliance stage looks for. Leaking one would invert the audit.
        $markdown = $this->renderer->convert('<!-- mentions MFA and AES-256 --><p>Nothing here.</p>');

        self::assertSame('Nothing here.', $markdown);
    }

    #[Test]
    public function it_collapses_whitespace_inside_a_block(): void
    {
        self::assertSame('one two three', $this->renderer->convert("<p>one\n   two\t\tthree</p>"));
    }

    #[Test]
    public function it_separates_blocks_with_a_blank_line(): void
    {
        self::assertSame("one\n\ntwo", $this->renderer->convert('<p>one</p><p>two</p>'));
    }

    #[Test]
    public function it_decodes_html_entities(): void
    {
        self::assertSame('AES-256 & TLS 1.3', $this->renderer->convert('<p>AES-256 &amp; TLS 1.3</p>'));
    }

    #[Test]
    public function it_returns_an_empty_string_for_empty_input(): void
    {
        self::assertSame('', $this->renderer->convert(''));
        self::assertSame('', $this->renderer->convert('<p></p><div>   </div>'));
    }

    #[Test]
    public function it_keeps_list_items_as_separate_blocks(): void
    {
        self::assertSame("MFA\n\nSOC2", $this->renderer->convert('<ul><li>MFA</li><li>SOC2</li></ul>'));
    }
}
