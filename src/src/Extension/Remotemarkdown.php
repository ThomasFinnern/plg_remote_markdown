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
use Finnern\Plugin\Content\RemoteMarkdown\Helper\RemoteFile;
use Finnern\Plugin\Content\RemoteMarkdown\Helper\TagOptions;
use Joomla\CMS\Language\Text;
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
                    //--- load, convert, insert replacement ----------------------

                    $html = $this->tagToHtml(substr($userText, strlen(self::MARKER)));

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
     * Turns the text of one tag (after 'remotemarkdown:') into HTML or into an error message.
     *
     * @param   string  $tagText  e.g. 'footnotes>https://...' or 'https://...'
     *
     * @return  string  HTML
     */
    private function tagToHtml(string $tagText): string
    {
        [$fileUrl, $tagOptions] = (new TagOptions())->parse($tagText);

        $file = (new RemoteFile())->fetch($fileUrl, (int) $this->params->get('timeout', RemoteFile::TIMEOUT_DEFAULT));

        if (!$file['ok']) {
            return $this->errorHtml($file['error'], $file['detail']);
        }

        // exchange relative links in md file to absolute links (base: the URL actually loaded)
        $markdown = mdLinks_rel2abs::relativeLinks2absolute($file['markdown'], $file['url']);

        try {
            return $this->markdownToHtml($markdown, $tagOptions);
        } catch (CommonMarkException | ConfigurationExceptionInterface $e) {
            return $this->errorHtml('PLG_CONTENT_REMOTEMARKDOWN_ERROR_CONVERT', $e->getMessage());
        }
    }

    /**
     * Converts markdown to HTML with league/commonmark.
     *
     * Converter options come from the plugin settings, overridden by the options of the tag.
     * Raw HTML is always escaped.
     *
     * @param   string                     $markdown    Markdown text.
     * @param   array<string, int|string>  $tagOptions  Valid options of the tag (see TagOptions).
     *
     * @return  string  HTML
     *
     * @throws  CommonMarkException | ConfigurationExceptionInterface  on conversion errors
     */
    private function markdownToHtml(string $markdown, array $tagOptions): string
    {
        $options = new Registry($this->params->toArray());

        foreach ($tagOptions as $name => $value) {
            $options->set($name, $value);
        }

        $options->set('html_input', self::HTML_INPUT);

        $converter = (new ConverterFactory())->create($options, Uri::getInstance()->getHost());

        return $converter->convert($markdown)->getContent();
    }

    /**
     * Builds an error message: short text for everyone, escaped details only in Joomla debug mode.
     *
     * @param   string  $languageKey  Language key of the short message.
     * @param   string  $detail       Technical detail (URL, HTTP status, exception text).
     *
     * @return  string  HTML paragraph.
     */
    private function errorHtml(string $languageKey, string $detail): string
    {
        $this->loadLanguage();

        $text = Text::_($languageKey);

        if ($detail !== '' && (bool) $this->getApplication()->get('debug')) {
            $text .= ' (' . htmlspecialchars($detail, ENT_QUOTES, 'UTF-8') . ')';
        }

        return '<p class="plg-remotemarkdown__error">' . $text . '</p>';
    }
}
