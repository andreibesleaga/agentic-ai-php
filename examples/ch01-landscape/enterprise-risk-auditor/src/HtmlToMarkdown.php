<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EnterpriseRiskAuditor;

/**
 * A deliberately tiny HTML → markdown renderer, standing in for Firecrawl's.
 *
 * Scope: enough for the `/security` pages checked into `fixtures/`. Headings
 * become `#` lines, block elements become paragraphs, and `<script>`,
 * `<style>`, `<head>` and HTML comments are dropped — the last one matters,
 * because the fixtures carry explanatory comments that name the very controls
 * the compliance stage looks for.
 *
 * This is NOT a general HTML converter, and it deliberately uses no parser: the
 * repo has no HTML-parsing dependency, and adding `ext-dom` to buy 20 lines
 * would be the wrong trade for a book example whose live path is Firecrawl.
 * See the README's "Production notes" for what to reach for at scale.
 */
final class HtmlToMarkdown
{
    /** Tags whose entire contents are noise for a compliance read. */
    private const string DROP_ELEMENTS = '#<(script|style|head)\b[^>]*>.*?</\1>#is';

    private const string COMMENTS = '#<!--.*?-->#s';

    /** Heading tag => the markdown prefix it becomes. */
    private const array HEADINGS = ['h1' => '#', 'h2' => '##', 'h3' => '###', 'h4' => '####'];

    /** Everything else that ends a block of text. */
    private const string BLOCK_ELEMENTS = 'p|li|div|section|article|header|footer|main|tr|br';

    public function convert(string $html): string
    {
        $text = preg_replace([self::COMMENTS, self::DROP_ELEMENTS], '', $html) ?? '';
        $text = $this->markHeadings($text);
        $text = preg_replace('#</?(' . self::BLOCK_ELEMENTS . ')\b[^>]*>#i', "\n\n", $text) ?? $text;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return $this->joinBlocks($text);
    }

    /** Turns `<h2>Foo</h2>` into a `## Foo` block, before the tags are stripped. */
    private function markHeadings(string $html): string
    {
        foreach (self::HEADINGS as $tag => $prefix) {
            $html = preg_replace("#<{$tag}\\b[^>]*>#i", "\n\n{$prefix} ", $html) ?? $html;
            $html = preg_replace("#</{$tag}>#i", "\n\n", $html) ?? $html;
        }

        return $html;
    }

    /** Collapses whitespace inside each block and drops the empty ones. */
    private function joinBlocks(string $text): string
    {
        $blocks = [];
        foreach (preg_split('/\n{2,}/', $text) ?: [] as $block) {
            $collapsed = trim(preg_replace('/\s+/u', ' ', $block) ?? '');
            if ($collapsed !== '') {
                $blocks[] = $collapsed;
            }
        }

        return implode("\n\n", $blocks);
    }
}
