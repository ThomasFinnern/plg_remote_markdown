<?php

/**
 * @package        remoteMarkdown
 * @subpackage     remoteMarkdown.plugin
 * @author         Thomas Finnern <InsideTheMachine.de>
 * @copyright  (c) 2022-2026 Thomas Finnern
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Finnern\Plugin\Content\RemoteMarkdown\Extension;

use Finnern\Plugin\Content\RemoteMarkdown\Helper\ConverterFactory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Event\Event;
use Joomla\Event\SubscriberInterface;
use Joomla\Registry\Registry;
use League\CommonMark\Exception\CommonMarkException;
use League\Config\Exception\ConfigurationExceptionInterface;

// no direct access
defined('_JEXEC') or die;

/**
 *
 */
class RemoteMarkdown extends CMSPlugin implements SubscriberInterface
{
    protected const string MARKER = 'remotemarkdown:';

    // optional parameters  have to be separated by '>' character and written before the HTML link
    // Excluded US-ASCII Characters disallowed within the URI syntax:
    // delims      = "<" | ">" | "#" | "%" | <">
    //  "#" is excluded because it is used to delimit a URI from a fragment identifier.
    //  "%" is excluded because it is used for the encoding of escaped characters
    //  "#" and "%" are reserved characters that must be used in a specific context
    protected const PARA_SEPARATOR = '>';

    // Raw HTML in the markdown file is always escaped, neither a setting nor a tag option can change it
    protected const string HTML_INPUT = 'escape';

    /**
     *
     * @return string[]
     *
     * @since version
     */
    public static function getSubscribedEvents(): array
    {
        return ['onContentPrepare' => 'replaceByRemoteMarkdown',//               'onContentAfterTitle' => 'addShortcodeSubtitle',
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
        if (!$this->getApplication()->isClient('site'))
        {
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
        if ($context !== "com_content.article" && $context !== "com_content.featured" && $context !== "com_content.category")
        {
            return;
        }

        // Nothing to change
        if (empty($article) || empty($article->text))
        {
            return;
        }

        $text = $article->text; // text of the article

        // find opening curly brackets ...
        $offset = 0;
        while (($start = strpos($text, "{", $offset)) !== false)
        {
            $offset = $start + 1;

            // find the corresponding closing bracket and extract the "userText"
            if ($end = strpos($text, "}", $start))
            {
                $userText = substr($text, $start + 1, $end - $start - 1);

                //--- Matches marker ----------------------------

                if (str_starts_with(strtolower($userText), self::MARKER))
                {
                    //--- Extract url and parameter ----------------------

                    $userData = substr($userText, strlen(self::MARKER));
                    [$fileUrl, $userParams] = $this->extractUrlAndParameter($userData);

                    // Remove all illegal characters from a url
                    $urlSanitized = filter_var($fileUrl, FILTER_SANITIZE_URL);

                    //--- Remote file  --------------------------------------------

                    // Validate url
                    if (filter_var($urlSanitized, FILTER_VALIDATE_URL))
                    {
                        $mdText = file_get_contents($urlSanitized);
                    }
                    else
                    {
                        $mdText = '';
                    }

                    //--- convert to html ----------------------

                    if (!empty ($mdText))
                    {
                        // ? prepared $userParams ?

                        // exchange relative links in md file to absolute links starting with
                        $mdAbsoluteLinks = mdLinks_rel2abs::relativeLinks2absolute($mdText, $urlSanitized);

                        $html = $this->markdownToHtml($mdAbsoluteLinks);

                    }
                    else
                    {
                        $html = '';
                    }

                    //--- insert replacement -----------------------------------------------

                    if (empty ($html))
                    {
                        $html = '{start of remotemarkdown found but file: "' . $fileUrl . '" or data not found. ' . '\n Sanitized URL: "' . $urlSanitized . '" }';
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

    /**
     * Converts markdown to HTML with league/commonmark.
     *
     * Converter options come from the plugin settings. Raw HTML is always escaped.
     *
     * @param   string  $markdown  Markdown text.
     *
     * @return  string  HTML, empty on a conversion error (the caller shows its error text then).
     */
    private function markdownToHtml(string $markdown): string
    {
        $options = new Registry($this->params->toArray());
        $options->set('html_input', self::HTML_INPUT);

        try {
            $converter = (new ConverterFactory())->create($options, Uri::getInstance()->getHost());

            return $converter->convert($markdown)->getContent();
        } catch (CommonMarkException | ConfigurationExceptionInterface) {
            return '';
        }
    }

    /**
     * Extract url and parameter
     *
     *
     * @param $userData ""
     *
     * @return array
     */
    private function extractUrlAndParameter($userData): array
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
        $separator = self::PARA_SEPARATOR; // '>';

        // find end separator
        $pos = strpos($userData, $separator);
        if ($pos)
        {
            // Link is behind separator
            $fileUrl        = substr($userData, $pos + 1);
            $userParameters = substr($userData, 0, $pos - 1);

            // $outTxt = '<br>$userParameters: "' . $userParameters . '"';

            $userParams = $this->extractParameters($userParameters);
        }
        else
        {
            $fileUrl = $userData;
        }

        return [$fileUrl, $userParams];
    }

    /**
     * User parameter prepared for extraction but not for use
     * In:
     * .
     * @param   string  $userParameters
     *
     * @return array
     * @since version
     */
    public function extractParameters(string $userParameters): array
    {
        $userParams = [];

        foreach (explode(';', $userParameters) as $userParameter)
        {

            $param = array_map('trim', explode(";", $userParameter));

            if (!count($param) > 0)
            {
                if (!count($param) > 1)
                {
                    $userParams [$param[0]] = $param[1];
                }
                else
                {
                    $userParams [$param[0]] = 1;
                }
            }
        }

        return $userParams;
    }

}


