<?php

namespace Finnern\Plugin\Content\RemoteMarkdown\Tests\Unit;

use Finnern\Plugin\Content\RemoteMarkdown\Helper\ConverterFactory;
use Joomla\Registry\Registry;
use PHPUnit\Framework\TestCase;

/**
 * Converter built from the settings (defaults as in the plugin manifest).
 */
final class ConverterFactoryTest extends TestCase
{
    /**
     * Converts markdown with the given options.
     *
     * @param array<string, int|string> $options
     */
    private function convert(string $markdown, array $options = []): string
    {
        $converter = (new ConverterFactory())->create(new Registry($options), 'example.org');

        return trim($converter->convert($markdown)->getContent());
    }

    public function testDefaultsShiftHeadingsAndAddIds(): void
    {
        $this->assertSame('<h2 id="title">Title</h2>', $this->convert('# Title'));
    }

    public function testHeadingOffsetZeroAndNoIds(): void
    {
        $this->assertSame('<h1>Title</h1>', $this->convert('# Title', ['heading_offset' => 0, 'heading_anchors' => 0]));
    }

    public function testHeadingNeverDeeperThanH6(): void
    {
        $this->assertSame('<h6>T</h6>', $this->convert('##### T', ['heading_offset' => 5, 'heading_anchors' => 0]));
    }

    public function testRawHtmlEscaped(): void
    {
        $this->assertSame('<p>&lt;b&gt;x&lt;/b&gt;</p>', $this->convert('<b>x</b>', ['html_input' => 'escape']));
    }

    public function testUnknownHtmlInputFallsBackToEscape(): void
    {
        $this->assertSame('<p>&lt;b&gt;x&lt;/b&gt;</p>', $this->convert('<b>x</b>', ['html_input' => 'nonsense']));
    }

    public function testUnsafeLinkBlocked(): void
    {
        $this->assertStringNotContainsString('javascript:', $this->convert('[x](javascript:alert(1))'));
    }

    public function testGfmTableWithBootstrapClass(): void
    {
        $html = $this->convert("| a | b |\n|---|---|\n| 1 | 2 |");

        $this->assertStringContainsString('<table class="table table-striped">', $html);
    }

    public function testCommonMarkFlavourHasNoTables(): void
    {
        $html = $this->convert("| a | b |\n|---|---|\n| 1 | 2 |", ['markdown_flavor' => 'commonmark']);

        $this->assertStringNotContainsString('<table', $html);
    }

    public function testBootstrapClassesOff(): void
    {
        $html = $this->convert("| a |\n|---|\n| 1 |", ['bootstrap_classes' => 0]);

        $this->assertStringContainsString('<table>', $html);
    }

    public function testSoftBreak(): void
    {
        $this->assertSame("<p>a\nb</p>", $this->convert("a\nb"));
        $this->assertSame("<p>a<br>\nb</p>", $this->convert("a\nb", ['soft_break' => 'br']));
    }

    public function testFootnotesOnlyWhenSwitchedOn(): void
    {
        $markdown = "a[^1]\n\n[^1]: note";

        $this->assertStringNotContainsString('footnote', $this->convert($markdown));
        $this->assertStringContainsString('footnote', $this->convert($markdown, ['footnotes' => 1]));
    }

    public function testExternalLinkNewWindowKeepsOwnSiteInternal(): void
    {
        $options = ['external_new_window' => 1];

        $this->assertStringContainsString('target="_blank"', $this->convert('[x](https://other.org/)', $options));
        $this->assertStringNotContainsString('target="_blank"', $this->convert('[x](https://example.org/)', $options));
    }
}
