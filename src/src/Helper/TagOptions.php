<?php

/**
 * @package        remoteMarkdown
 * @subpackage     plg_content_remotemarkdown
 * @author         Thomas Finnern <InsideTheMachine.de>
 * @copyright  (c) 2026-2026 Thomas Finnern
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Finnern\Plugin\Content\RemoteMarkdown\Helper;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Splits the text of a tag into URL and converter options.
 *
 *   {remotemarkdown:heading_offset=0;footnotes;soft_break=br>https://example.com/docs/readme.md}
 *
 * Options stand before the URL, separated by '>' (a character not allowed in URLs, RFC 3986).
 * Options are separated by ';', a value follows '=', a bare name means 1 (on).
 * Only known option names with valid values are returned, everything else is ignored,
 * so the plugin setting applies. Raw HTML handling is no option on purpose (always escaped).
 *
 * Pure PHP, no Joomla calls.
 */
class TagOptions
{
    /**
     * Separator between options and URL.
     */
    public const string URL_SEPARATOR = '>';

    /**
     * Option names with allowed values (list) or a value type.
     */
    private const array OPTIONS = [
        'markdown_flavor'     => ['gfm', 'commonmark'],
        'soft_break'          => ['newline', 'br'],
        'heading_offset'      => 'offset',
        'heading_anchors'     => 'switch',
        'footnotes'           => 'switch',
        'external_new_window' => 'switch',
        'external_nofollow'   => 'switch',
        'bootstrap_classes'   => 'switch',
    ];

    /**
     * Words accepted for on and off.
     */
    private const array SWITCH_ON  = ['1', 'yes', 'true', 'on'];
    private const array SWITCH_OFF = ['0', 'no', 'false', 'off'];

    /**
     * Splits the tag text (after 'remotemarkdown:') into URL and options.
     *
     * @param   string  $tagText  e.g. 'footnotes;heading_offset=2>https://...' or 'https://...'
     *
     * @return  array{0: string, 1: array<string, int|string>}  URL (trimmed) and valid options.
     */
    public function parse(string $tagText): array
    {
        $pos = strpos($tagText, self::URL_SEPARATOR);

        if ($pos === false) {
            return [trim($tagText), []];
        }

        return [trim(substr($tagText, $pos + 1)), $this->parseOptions(substr($tagText, 0, $pos))];
    }

    /**
     * Parses 'name=value;name;...' into valid options.
     *
     * @param   string  $optionText  Text before the URL separator.
     *
     * @return  array<string, int|string>
     */
    public function parseOptions(string $optionText): array
    {
        $options = [];

        foreach (explode(';', $optionText) as $part) {
            [$name, $value] = array_pad(explode('=', $part, 2), 2, '1');

            $name  = strtolower(trim($name));
            $value = strtolower(trim($value));

            if (!\array_key_exists($name, self::OPTIONS)) {
                continue;
            }

            $valid = $this->validValue(self::OPTIONS[$name], $value);

            if ($valid !== null) {
                $options[$name] = $valid;
            }
        }

        return $options;
    }

    /**
     * Checks a value against its rule.
     *
     * @param   string[]|string  $rule   Allowed values, 'switch' (on/off) or 'offset' (0-5).
     * @param   string           $value  Lower-case value.
     *
     * @return  int|string|null  Normalized value, null if invalid.
     */
    private function validValue(array|string $rule, string $value): int|string|null
    {
        if (\is_array($rule)) {
            return \in_array($value, $rule, true) ? $value : null;
        }

        if ($rule === 'offset') {
            return preg_match('/^[0-5]$/', $value) ? (int) $value : null;
        }

        if (\in_array($value, self::SWITCH_ON, true)) {
            return 1;
        }

        return \in_array($value, self::SWITCH_OFF, true) ? 0 : null;
    }
}
