<?php

/**
 * @package        remoteMarkdown
 * @subpackage     plg_content_remotemarkdown
 * @author         Thomas Finnern <InsideTheMachine.de>
 * @copyright  (c) 2026-2026 Thomas Finnern
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Finnern\Plugin\Content\RemoteMarkdown\Helper;

use Joomla\Http\HttpFactory;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Loads a remote markdown file (same checks as mod_remotemarkdown), optionally conditional with an ETag.
 */
class RemoteFile
{
    /**
     * Allowed range and default of the timeout setting in seconds.
     */
    public const int TIMEOUT_MIN     = 1;
    public const int TIMEOUT_MAX     = 60;
    public const int TIMEOUT_DEFAULT = 10;

    /**
     * Language key prefix of the error messages.
     */
    private const string ERROR_PREFIX = 'PLG_CONTENT_REMOTEMARKDOWN_ERROR_';

    /**
     * Loads the markdown file.
     *
     * A GitHub file page URL is changed to the raw file URL first. The returned 'url' is the URL
     * actually loaded, it is the base for relative links.
     *
     * With an ETag of a cached version it is sent as If-None-Match; on 304 Not Modified the result
     * has notModified = true, ok = true and no markdown.
     *
     * @param   string  $url      URL as written in the tag.
     * @param   int     $timeout  Timeout in seconds (limited to the allowed range).
     * @param   string  $etag     ETag of the cached version ('' = none).
     *
     * @return  array{ok: bool, notModified: bool, markdown: string, url: string, etag: string, error: string, detail: string}
     *          etag = ETag of the response, error = language key of the short message,
     *          detail = technical detail ('' on success).
     */
    public function fetch(string $url, int $timeout, string $etag = ''): array
    {
        $url = $this->toRawUrl(trim($url));

        if (!$this->isHttpUrl($url)) {
            return $this->failure($url, 'URL', $url);
        }

        try {
            $headers  = $etag === '' ? [] : ['If-None-Match' => $etag];
            $response = (new HttpFactory())->getHttp()->get($url, $headers, $this->limitTimeout($timeout));
        } catch (\Exception $e) {
            return $this->failure($url, 'REQUEST', $e->getMessage());
        }

        $status = $response->getStatusCode();

        if ($status === 304 && $etag !== '') {
            return [
                'ok' => true, 'notModified' => true, 'markdown' => '', 'url' => $url,
                'etag' => $etag, 'error' => '', 'detail' => '',
            ];
        }

        if ($status !== 200) {
            return $this->failure($url, 'STATUS', 'HTTP ' . $status);
        }

        $markdown = (string) $response->getBody();

        if (trim($markdown) === '') {
            return $this->failure($url, 'EMPTY', $url);
        }

        return [
            'ok' => true, 'notModified' => false, 'markdown' => $markdown, 'url' => $url,
            'etag' => $response->getHeaderLine('ETag'), 'error' => '', 'detail' => '',
        ];
    }

    /**
     * Converts a GitHub file page URL into the URL of the raw file, other URLs are returned unchanged.
     *
     * https://github.com/{user}/{repo}/blob/{ref}/{path}
     *   -> https://raw.githubusercontent.com/{user}/{repo}/{ref}/{path}
     * Query (e.g. ?plain=1) and fragment of the page URL are dropped, the raw file does not use them.
     *
     * @param   string  $url  URL as written in the tag.
     *
     * @return  string
     */
    public function toRawUrl(string $url): string
    {
        $pattern = '#^https?://(?:www\.)?github\.com/([^/?\#]+)/([^/?\#]+)/blob/([^?\#]+)#i';

        if (!preg_match($pattern, $url, $match)) {
            return $url;
        }

        return 'https://raw.githubusercontent.com/' . $match[1] . '/' . $match[2] . '/' . $match[3];
    }

    /**
     * Limits a timeout to the allowed range.
     *
     * @param   int  $timeout  Timeout in seconds.
     *
     * @return  int
     */
    public function limitTimeout(int $timeout): int
    {
        return max(self::TIMEOUT_MIN, min(self::TIMEOUT_MAX, $timeout));
    }

    /**
     * Checks that the URL is valid and uses http or https.
     *
     * @param   string  $url  URL to check.
     *
     * @return  bool
     */
    private function isHttpUrl(string $url): bool
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return ($scheme === 'http' || $scheme === 'https') && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    /**
     * Result of a failed load.
     *
     * @param   string  $url     URL that was tried.
     * @param   string  $error   Error name, appended to the language key prefix.
     * @param   string  $detail  Technical detail.
     *
     * @return  array{ok: bool, notModified: bool, markdown: string, url: string, etag: string, error: string, detail: string}
     */
    private function failure(string $url, string $error, string $detail): array
    {
        return [
            'ok' => false, 'notModified' => false, 'markdown' => '', 'url' => $url,
            'etag' => '', 'error' => self::ERROR_PREFIX . $error, 'detail' => $detail,
        ];
    }
}
