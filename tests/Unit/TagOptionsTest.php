<?php

namespace Finnern\Plugin\Content\RemoteMarkdown\Tests\Unit;

use Finnern\Plugin\Content\RemoteMarkdown\Helper\TagOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Splitting the tag text into URL and converter options.
 */
final class TagOptionsTest extends TestCase
{
    private TagOptions $tagOptions;

    protected function setUp(): void
    {
        $this->tagOptions = new TagOptions();
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: array<string, int|string>}>
     */
    public static function parseProvider(): array
    {
        return [
            'url only'                     => ['https://x.org/a.md', 'https://x.org/a.md', []],
            'url trimmed'                  => [' https://x.org/a.md ', 'https://x.org/a.md', []],
            'last char before > kept'      => ['footnotes>https://x.org/a.md', 'https://x.org/a.md', ['footnotes' => 1]],
            'separator at position 0'      => ['>https://x.org/a.md', 'https://x.org/a.md', []],
            'several options with spaces'  => [
                'heading_offset=0; soft_break = BR ;footnotes=no>https://x.org/a.md',
                'https://x.org/a.md',
                ['heading_offset' => 0, 'soft_break' => 'br', 'footnotes' => 0],
            ],
            'only first > separates'       => ['footnotes>https://x.org/a.md?x=>y', 'https://x.org/a.md?x=>y', ['footnotes' => 1]],
        ];
    }

    /**
     * @param array<string, int|string> $options
     */
    #[DataProvider('parseProvider')]
    public function testParse(string $tagText, string $url, array $options): void
    {
        $this->assertSame([$url, $options], $this->tagOptions->parse($tagText));
    }

    /**
     * @return array<string, array{0: string, 1: array<string, int|string>}>
     */
    public static function optionsProvider(): array
    {
        return [
            'raw html is no option'       => ['html_input=allow', []],
            'unknown name ignored'        => ['foo=1', []],
            'empty parts ignored'         => [';;', []],
            'offset out of range'         => ['heading_offset=9', []],
            'offset not a number'         => ['heading_offset=1a', []],
            'switch word unknown'         => ['footnotes=maybe', []],
            'flavour unknown'             => ['markdown_flavor=x', []],
            'name case-insensitive'       => ['FootNotes', ['footnotes' => 1]],
            'value case-insensitive'      => ['markdown_flavor=CommonMark', ['markdown_flavor' => 'commonmark']],
            'later option wins'           => ['heading_offset=2;heading_offset=3', ['heading_offset' => 3]],
            'switch words on'             => [
                'heading_anchors=yes;footnotes=true;external_new_window=on;external_nofollow=1',
                ['heading_anchors' => 1, 'footnotes' => 1, 'external_new_window' => 1, 'external_nofollow' => 1],
            ],
            'switch words off'            => [
                'heading_anchors=no;footnotes=false;external_new_window=off;bootstrap_classes=0',
                ['heading_anchors' => 0, 'footnotes' => 0, 'external_new_window' => 0, 'bootstrap_classes' => 0],
            ],
        ];
    }

    /**
     * @param array<string, int|string> $expected
     */
    #[DataProvider('optionsProvider')]
    public function testParseOptions(string $optionText, array $expected): void
    {
        $this->assertSame($expected, $this->tagOptions->parseOptions($optionText));
    }
}
