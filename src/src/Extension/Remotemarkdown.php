<?php

/**
 * @package        remoteMarkdown
 * @subpackage     remoteMarkdown.plugin
 * @author         Thomas Finnern <InsideTheMachine.de>
 * @copyright  (c) 2022-2026 Thomas Finnern
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Finnern\Plugin\Content\RemoteMarkdown\Extension;

use Finnern\Plugin\Content\RemoteMarkdown\Parsedown\Parsedown;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\Event;
use Joomla\Event\SubscriberInterface;

// no direct access
defined('_JEXEC') or die;

class RemoteMarkdown extends CMSPlugin implements SubscriberInterface
{
    protected const MARKER = 'remotemarkdown:';

    // optional parameters  have to be separated by '>' character and written before the HTML link
    // Excluded US-ASCII Characters disallowed within the URI syntax:
    // delims      = "<" | ">" | "#" | "%" | <">
    //  "#" is excluded because it is used to delimit a URI from a fragment identifier.
    //  "%" is excluded because it is used for the encoding of escaped characters
    //  "#" and "%" are reserved characters that must be used in a specific context
    protected const PARA_SEPARATOR = '>';

    /**
     *
     * @return string[]
     *
     * @since version
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onContentPrepare' => 'replaceByRemoteMarkdown',
            //               'onContentAfterTitle' => 'addShortcodeSubtitle',
        ];
    }

    // ToDo: description above function ....
    // this will be called whenever the onContentPrepare event is triggered
    public function replaceByRemoteMarkdown(Event $event): void
    {
        /* This function processes the text of an article being presented on the site.
         * It replaces any text of the form "{remotemarkdown:https://...}" where
         * the string between : and } will be used as external url pointing to a
         * markdown file
         *
         *
         */

        // The line below restricts the functionality to the site (ie not on api)
        // You may not want this, so you need to consider this in your own plugins
        if (!$this->getApplication()->isClient('site')) {
            return;
        }

        // ToDo: check manual.joomla.org  -> plugins and change accordingly
        // use this format to get the arguments for both Joomla 4 and Joomla 5
        // In Joomla 4 a generic Event is passed
        // In Joomla 5 a concrete ContentPrepareEvent is passed
        [$context, $article, $params, $page] = array_values($event->getArguments());
        //// ToDo: use following (better check manual.joomla.org -> plugins
        //$context = $event->getArgument('context');
        //$article = $event->getArgument('article');
        //$params  = $event->getArgument('params'); // spelling ?

        // check for allowed content type
        if ($context !== "com_content.article"
            && $context !== "com_content.featured"
            && $context !== "com_content.category") {
            return;
        }

        // Nothing to change
        if (empty($article) || empty($article->text)) {
            return;
        }

        $text = $article->text; // text of the article

        // find opening curly brackets ...
        $offset = 0;
        while (($start = strpos($text, "{", $offset)) !== false) {
            $offset = $start + 1;

            // find the corresponding closing bracket and extract the "userText"
            if ($end = strpos($text, "}", $start)) {
                $userText = substr($text, $start + 1, $end - $start - 1);

                //--- Matches marker ----------------------------

                if (str_starts_with(strtolower($userText), self::MARKER)) {
                    //--- Extract url and parameter) ----------------------

                    $userData = substr($userText, strlen(self::MARKER));
                    [$fileUrl, $userParams] = $this->extractUrlAndParameter($userData);

                    // Remove all illegal characters from a url
                    $urlSanitized = filter_var($fileUrl, FILTER_SANITIZE_URL);

                    //--- Remote file  --------------------------------------------

                    // Validate url
                    if (filter_var($urlSanitized, FILTER_VALIDATE_URL)) {
                        $mdText = file_get_contents($urlSanitized);
                    } else {
                        $mdText = '';
                    }

                    //--- convert to html ----------------------

                    if (!empty ($mdText)) {
                        // ? prepared $userParams ?

                        // exchange relative links in md file to absolute links starting with
                        $mdAbsoluteLinks = $this->forceAbsoluteLinks ($mdText, $urlSanitized);

                        // ToDo: test $parseDown = new parsedown(true);
                        $parseDown = new parsedown();

                        //Test output: $html = $parseDown->text('**Hello _Parsedown_**');
                        $html = $parseDown->text($mdAbsoluteLinks);

                    } else {
                        $html = '';
                    }

                    //--- insert replacement -----------------------------------------------

                    if (empty ($html)) {
                        $html = '{start of remotemarkdown found but file: "' . $fileUrl . '" or data not found. '
                            . '\n Sanitized URL: "' . $urlSanitized . '" }';
                    }
//					else
//					{
//	                    // $text = substr_replace($text, htmlspecialchars($html), $start, $end - $start + 1);
//                  }

                    $text = substr_replace($text, $html, $start, $end - $start + 1);

                    $offset = $start + strlen($html);
                    // $test = substr($text, $offset);
                }
            }

// does jump to unintended { xyz... } brackets
//			if ($offset < $end)
//			{
//				$offset = $end;
//			}
        }

        /**
         * // ToDo: show link as option
         * // $outTxt .= '<br>$link: "' . $link . '"';
         *
         * // ToDo: show user parameter as option
         * // ToDo: Tell user parameter
         * foreach ($userParams as $key => $value)
         * {
         * $outTxt .= '<br>...$userParameter: "' . $key . '": ' . $value . '"';
        * }
         * /**/


        /**
         * // if no match found replace it with an error string
         * if (!$match_found) {
         * $this->loadLanguage();  // you need to load the plugin's language constants before using them
         * // (alternatively you can set:  protected $autoloadLanguage = true; and Joomla will load it for you)
         * $text = substr_replace($text, Text::_('PLG_CONTENT_SHORTCODES_NO_MATCH'), $start, $end - $start + 1);
         * }
         * /**/

        // now update the article text with the processed text
        $article->text = $text;
    }

    private function extractUrlAndParameter($userData)
    {
        $fileUrl    = '';
        $userParams = [];

        //--- optional parameters --------------------------------------------

        // optional parameters  have to be separated by '>' character and written before the HTML link

        // Excluded US-ASCII Characters disallowed within the URI syntax:
        // delims      = "<" | ">" | "#" | "%" | <">
        //  "#" is excluded because it is used to delimit a URI from a fragment identifier.
        //  "%" is excluded because it is used for the encoding of escaped characters
        //  "#" and "%" are reserved characters that must be used in a specific context
        $separator = '>';

        // find end separator
        $pos = strpos($userData, self::PARA_SEPARATOR);
        if ($pos) {
            // Link is behind separator
            $fileUrl        = substr($userData, $pos + 1);
            $userParameters = substr($userData, 0, $pos - 1);

            // $outTxt = '<br>$userParameters: "' . $userParameters . '"';

            $userParams = $this->extractParameters($userParameters);
        } else {
            $fileUrl = $userData;
        }


        return [$fileUrl, $userParams];
    }

    /**
     * User parameter prepared for extraction but not for use
     *
     *
     * @param   string  $userParameters
     * @param   array   $userParams
     *
     * @return array
     */
    public function extractParameters(string $userParameters): array
    {
        $userParams = [];

        foreach (explode(';', $userParameters) as $userParameter) {
            $param = array_map('trim', explode(";", $userParameter));

            if (!count($param) > 0) {
                if (!count($param) > 1) {
                    $userParams [$param[0]] = $param[1];
                } else {
                    $userParams [$param[0]] = 1;
                }
            }
        }

        return $userParams;
    }

/**
 * Exchange relative links in a md file to absolute links
 * The relative links refer to the specified baseUrl.
 * Dot segments (./ and ../) are normalized, fenced code blocks stay unchanged.
 *
 * @param string $mdText a markdown article with absolute or relative links
 * @param string $baseUrl the start of relative links in md text
 * @return string
 */
private function forceAbsoluteLinks(string $mdText, string $baseUrl): string
{
    // save for no changes
    $mdAbsoluteLinks = $mdText;

    if ( ! empty($mdText) && ! empty($baseUrl)) {

        $baseUrl = rtrim($baseUrl, '/') . '/';

        // scheme + host (+ port) for root-relative links like "/docs/a.md"
        $parts  = parse_url($baseUrl);
        $origin = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '')
                . (isset($parts['port']) ? ':' . $parts['port'] : '');

        $mdAbsoluteLinks = $this->convertOutsideCodeFences($mdText, $baseUrl, $origin);
    }

    return $mdAbsoluteLinks;
}

    /**
     * Converts all links of a markdown text, except those inside fenced code blocks
     *
     * @param string $mdText markdown text
     * @param string $baseUrl base url with trailing slash
     * @param string $origin scheme + host (+ port) of the base url
     * @return string
     */
    private function convertOutsideCodeFences(string $mdText, string $baseUrl, string $origin): string
    {
        $lines    = preg_split('~(?<=\n)~', $mdText, -1, PREG_SPLIT_NO_EMPTY);
        $result   = '';
        $buffer   = '';   // text outside code fences, waiting for conversion
        $fenceEnd = null; // regex of the closing fence while inside a code block

        foreach ($lines as $line) {
            if ($fenceEnd === null) {
                if (preg_match('~^ {0,3}(`{3,}|~{3,})~', $line, $m)) {
                    // opening fence: flush the text before it
                    $result  .= $this->convertLinksInText($buffer, $baseUrl, $origin);
                    $buffer   = '';
                    $result  .= $line;
                    $fenceEnd = '~^ {0,3}' . preg_quote($m[1][0], '~')
                        . '{' . strlen($m[1]) . ',}[ \t]*\r?\n?$~';
                } else {
                    $buffer .= $line;
                }
            } else {
                // inside code block: copy unchanged
                $result .= $line;
                if (preg_match($fenceEnd, $line)) {
                    $fenceEnd = null;
                }
            }
        }

        return $result . $this->convertLinksInText($buffer, $baseUrl, $origin);
    }

    /**
     * Converts all links in a piece of markdown that contains no fenced code
     *
     * @param string $text markdown text without code fences
     * @param string $baseUrl base url with trailing slash
     * @param string $origin scheme + host (+ port) of the base url
     * @return string
     */
    private function convertLinksInText(string $text, string $baseUrl, string $origin): string
    {
        // inline links and images: [text](url "title") / ![alt](url)
        $text = preg_replace_callback(
            '~(\]\(\s*)(<[^>\s]+>|[^)\s]+)~',
            fn(array $m) => $m[1] . $this->resolveUrl($m[2], $baseUrl, $origin),
            $text
        );

        // reference definitions: [id]: url "title"
        return preg_replace_callback(
            '~^(\s{0,3}\[[^\]]+\]:\s*)(<[^>\s]+>|\S+)~m',
            fn(array $m) => $m[1] . $this->resolveUrl($m[2], $baseUrl, $origin),
            $text
        );
    }

    /**
     * Converts a single url, leaves absolute urls, anchors etc. untouched
     *
     * @param string $url url as found in the markdown, optionally wrapped in <>
     * @param string $baseUrl base url with trailing slash
     * @param string $origin scheme + host (+ port) of the base url
     * @return string
     */
    private function resolveUrl(string $url, string $baseUrl, string $origin): string
    {
        $wrapped = false;
        if (strlen($url) > 1 && $url[0] === '<' && substr($url, -1) === '>') {
            $url     = substr($url, 1, -1);
            $wrapped = true;
        }

        if ($url !== '' && $url[0] !== '#'
            // has scheme (http:, mailto:, tel:, data: ...) or is protocol-relative (//host)
            && ! preg_match('~^([a-z][a-z0-9+.\-]*:|//)~i', $url)
        ) {
            $url = $this->normalizeUrl(($url[0] === '/' ? $origin : $baseUrl) . $url);
        }

        return $wrapped ? '<' . $url . '>' : $url;
    }

    /**
     * Removes "." and ".." segments from the path of an absolute url
     *
     * @param string $url absolute url
     * @return string
     */
    private function normalizeUrl(string $url): string
    {
        if ( ! preg_match('~^([a-z][a-z0-9+.\-]*://[^/?#]*)([^?#]*)(.*)$~is', $url, $m)) {
            return $url;
        }
        [, $prefix, $path, $suffix] = $m;

        $segments = explode('/', ltrim($path, '/'));
        $out      = [];
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                array_pop($out); // never goes above the root
                continue;
            }
            $out[] = $segment;
        }

        $trailingSlash = $path !== '' && (substr($path, -1) === '/'
                || in_array(end($segments), ['.', '..'], true));

        $newPath = '/' . implode('/', $out) . ($trailingSlash && $out ? '/' : '');

        return $prefix . $newPath . $suffix;
    }

}


