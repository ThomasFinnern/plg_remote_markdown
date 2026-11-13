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
                    $urlSanitize = filter_var($fileUrl, FILTER_SANITIZE_URL);


                    //--- Remote file  --------------------------------------------

                    // Validate url
                    if (filter_var($urlSanitize, FILTER_VALIDATE_URL)) {
                        $mdText = file_get_contents($urlSanitize);
                    } else {
                        $mdText = '';
                    }

                    //--- convert to html ----------------------

                    if (!empty ($mdText)) {
                        // ? prepared $userParams ?

                        // ToDo: test $parseDown = new parsedown(true);
                        $parseDown = new parsedown();

                        //Test output: $html = $parseDown->text('**Hello _Parsedown_**');
                        $html = $parseDown->text($mdText);

		                // Rewrite relative image/link URLs so they resolve against the
		                // location of the remote markdown file instead of the Joomla page.
		                $html = $this->makeUrlsAbsolute($html, $urlSanitize);
                    } else {
                        $html = '';
                    }

                    //--- insert replacement -----------------------------------------------

                    if (empty ($html)) {
                        $html = '{start of remotemarkdown found but file: "' . $fileUrl . '" or data not found. '
                            . '\n Sanitized URL: "' . $urlSanitize . '" }';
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
     * Rewrites relative "src" (img) and "href" (a) attributes in the given HTML
     * fragment into absolute URLs, resolved against $baseUrl (the URL of the
     * remote markdown file). Absolute URLs, protocol-relative URLs ("//..."),
     * data: URIs, mailto: links and pure #fragment links are left untouched.
     *
     * @param string $html
     * @param string $baseUrl
     * @return string
     */
    private function makeUrlsAbsolute(string $html, string $baseUrl): string
    {
        if (empty($html)) {
            return $html;
        }

        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        // Wrap in a div and force UTF-8 so DOMDocument doesn't mangle special
        // characters or try to guess an encoding.
        $doc->loadHTML('<?xml encoding="utf-8" ?><div>' . $html . '</div>');
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $wrapper = $doc->getElementsByTagName('div')->item(0);

        if ($wrapper === null) {
            return $html;
        }

        $xpath = new \DOMXPath($doc);

        foreach ($xpath->query('.//img[@src]', $wrapper) as $img) {
            $img->setAttribute('src', $this->resolveUrl($baseUrl, $img->getAttribute('src')));
        }

        foreach ($xpath->query('.//a[@href]', $wrapper) as $a) {
            $href = $a->getAttribute('href');
            if ($href === '' || $href[0] === '#') {
                continue; // in-page anchor, leave as-is
            }
            $a->setAttribute('href', $this->resolveUrl($baseUrl, $href));
        }

        $result = '';
        foreach ($wrapper->childNodes as $child) {
            $result .= $doc->saveHTML($child);
        }

        return $result;
    }

    /**
     * Resolves a (possibly relative) URL against a base URL, RFC3986-style.
     *
     * @param string $base Absolute URL of the remote markdown file
     * @param string $rel  URL found in the markdown/HTML; may be relative
     * @return string Absolute URL
     */
    private function resolveUrl(string $base, string $rel): string
    {
        // Already absolute, protocol-relative, data: or mailto: -> leave untouched
        if ($rel === '' || preg_match('#^([a-z][a-z0-9+.\-]*:)?//#i', $rel) === 1
            || str_starts_with($rel, 'data:') || str_starts_with($rel, 'mailto:'))
        {
            return $rel;
        }

        $baseParts = parse_url($base);

        if ($baseParts === false || empty($baseParts['scheme']) || empty($baseParts['host'])) {
            return $rel; // cannot determine a base, leave as-is
        }

        $scheme = $baseParts['scheme'];
        $host   = $baseParts['host'];
        $port   = isset($baseParts['port']) ? ':' . $baseParts['port'] : '';
        $basePath = $baseParts['path'] ?? '/';

        if ($rel[0] === '/') {
            // root-relative: relative to the host of the markdown file
            $path = $rel;
        } else {
            // relative to the directory the markdown file lives in
            $baseDir = substr($basePath, 0, strrpos($basePath, '/') + 1);
            $path = $baseDir . $rel;
        }

        // Normalise "." and ".." segments
        $segments = explode('/', $path);
        $resolved = [];
        foreach ($segments as $segment) {
            if ($segment === '.' || $segment === '') {
                continue;
            }
            if ($segment === '..') {
                array_pop($resolved);
                continue;
            }
            $resolved[] = $segment;
        }

        return $scheme . '://' . $host . $port . '/' . implode('/', $resolved);
    }

}


