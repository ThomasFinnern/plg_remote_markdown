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
use Finnern\Plugin\Content\RemoteMarkdown\Helper\HtmlCache;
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
     * With cache on, the HTML is stored together with the ETag of the remote file. Within the
     * cache time the stored HTML is returned. After it, the server is asked with If-None-Match:
     * on 304 Not Modified the stored HTML is reused, otherwise the file is converted again.
     * Error messages are never cached.
     *
     * @param   string  $tagText  e.g. 'footnotes>https://...' or 'https://...'
     *
     * @return  string  HTML
     */
    private function tagToHtml(string $tagText): string
    {
        [$fileUrl, $tagOptions] = (new TagOptions())->parse($tagText);

        $options  = $this->converterOptions($tagOptions);
        $siteHost = Uri::getInstance()->getHost();

        if (!(bool) $this->params->get('cache_enabled', 1)) {
            return $this->loadAndConvert($fileUrl, $options, $siteHost, '')['html'];
        }

        $cache = new HtmlCache((int) $this->params->get('cache_lifetime', HtmlCache::LIFETIME_DEFAULT));
        $key   = HtmlCache::key((new RemoteFile())->toRawUrl(trim($fileUrl)), $siteHost, $options->toString());
        $entry = $cache->read($key);

        if ($entry !== null && $cache->isFresh($entry)) {
            return $entry['html'];
        }

        $result = $this->loadAndConvert($fileUrl, $options, $siteHost, $entry['etag'] ?? '');

        if ($result['notModified'] && $entry !== null) {
            $cache->store($key, $entry['html'], $entry['etag']);

            return $entry['html'];
        }

        if ($result['ok']) {
            $cache->store($key, $result['html'], $result['etag']);
        }

        return $result['html'];
    }

    /**
     * Loads the remote file and converts it.
     *
     * @param   string    $fileUrl   URL as written in the tag.
     * @param   Registry  $options   Converter options in effect.
     * @param   string    $siteHost  Host of this Joomla site.
     * @param   string    $etag      ETag of the cached version ('' = none), sent as If-None-Match.
     *
     * @return  array{html: string, ok: bool, etag: string, notModified: bool}
     *          html = HTML or error message ('' when not modified).
     */
    private function loadAndConvert(string $fileUrl, Registry $options, string $siteHost, string $etag): array
    {
        $timeout = (int) $this->params->get('timeout', RemoteFile::TIMEOUT_DEFAULT);
        $file    = (new RemoteFile())->fetch($fileUrl, $timeout, $etag);

        if ($file['notModified']) {
            return ['html' => '', 'ok' => true, 'etag' => $file['etag'], 'notModified' => true];
        }

        if (!$file['ok']) {
            return $this->failure($file['error'], $file['detail']);
        }

        // exchange relative links in md file to absolute links (base: the URL actually loaded)
        $markdown = mdLinks_rel2abs::relativeLinks2absolute($file['markdown'], $file['url']);

        try {
            $html = (new ConverterFactory())->create($options, $siteHost)->convert($markdown)->getContent();
        } catch (CommonMarkException | ConfigurationExceptionInterface $e) {
            return $this->failure('PLG_CONTENT_REMOTEMARKDOWN_ERROR_CONVERT', $e->getMessage());
        }

        return ['html' => $html, 'ok' => true, 'etag' => $file['etag'], 'notModified' => false];
    }

    /**
     * Converter options in effect: plugin settings, overridden by the options of the tag.
     * Raw HTML is always escaped.
     *
     * @param   array<string, int|string>  $tagOptions  Valid options of the tag (see TagOptions).
     *
     * @return  Registry
     */
    private function converterOptions(array $tagOptions): Registry
    {
        $options = new Registry($this->params->toArray());

        foreach ($tagOptions as $name => $value) {
            $options->set($name, $value);
        }

        $options->set('html_input', self::HTML_INPUT);

        return $options;
    }

    /**
     * Result of a failed load or conversion: error message, not cacheable.
     *
     * @param   string  $languageKey  Language key of the short message.
     * @param   string  $detail       Technical detail.
     *
     * @return  array{html: string, ok: bool, etag: string, notModified: bool}
     */
    private function failure(string $languageKey, string $detail): array
    {
        return ['html' => $this->errorHtml($languageKey, $detail), 'ok' => false, 'etag' => '', 'notModified' => false];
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
