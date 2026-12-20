<?php

/**
 * @package        remoteMarkdown
 * @subpackage     plg_content_remotemarkdown
 * @author         Thomas Finnern <InsideTheMachine.de>
 * @copyright  (c) 2026-2026 Thomas Finnern
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Finnern\Plugin\Content\RemoteMarkdown\Helper;

use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\OutputController;
use Joomla\CMS\Factory;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Cache of converted HTML together with the ETag of the remote file (same as mod_remotemarkdown).
 *
 * Own cache group, forced on, so it works even when caching is off in the global configuration.
 * Entries are kept longer than the cache time (freshness is checked with isFresh()),
 * so the ETag is still available for the conditional request after the cache time.
 */
class HtmlCache
{
    /**
     * Default cache time in minutes and the plugin's own cache group.
     */
    public const int LIFETIME_DEFAULT = 60;
    public const string GROUP         = 'plg_content_remotemarkdown';

    /**
     * Minimum time in minutes a cache entry is kept (7 days), so its ETag can be used after the cache time.
     */
    private const int STORE_MINUTES = 10080;

    /**
     * Cache time in minutes (at least 1).
     */
    private int $lifetime;

    /**
     * Output cache controller of the cache group.
     */
    private OutputController $cache;

    /**
     * @param   int  $lifetime  Cache time in minutes.
     */
    public function __construct(int $lifetime)
    {
        $this->lifetime = max(1, $lifetime);

        /** @var OutputController $cache */
        $cache = Factory::getContainer()
            ->get(CacheControllerFactoryInterface::class)
            ->createCacheController('output', [
                'defaultgroup' => self::GROUP,
                'lifetime'     => max(self::STORE_MINUTES, $this->lifetime),
                'caching'      => true,
            ]);

        $this->cache = $cache;
    }

    /**
     * Cache key from URL, site host and all options in effect, so any change gives a new key.
     *
     * @param   string  $url       URL of the remote file (raw URL).
     * @param   string  $siteHost  Host of this Joomla site.
     * @param   string  $options   Options in effect, serialized.
     *
     * @return  string
     */
    public static function key(string $url, string $siteHost, string $options): string
    {
        return md5($url . '|' . $siteHost . '|' . $options);
    }

    /**
     * Reads a cache entry.
     *
     * @param   string  $key  Cache key.
     *
     * @return  array{html: string, etag: string, checked: int}|null  Null if missing or invalid.
     */
    public function read(string $key): ?array
    {
        $data  = $this->cache->get($key);
        $entry = \is_string($data) ? json_decode($data, true) : null;

        if (
            !\is_array($entry)
            || !\is_string($entry['html'] ?? null)
            || !\is_string($entry['etag'] ?? null)
            || !\is_int($entry['checked'] ?? null)
        ) {
            return null;
        }

        return ['html' => $entry['html'], 'etag' => $entry['etag'], 'checked' => $entry['checked']];
    }

    /**
     * Checks whether an entry was checked against the remote file within the cache time.
     *
     * @param   array{html: string, etag: string, checked: int}  $entry  Cache entry.
     *
     * @return  bool
     */
    public function isFresh(array $entry): bool
    {
        return time() - $entry['checked'] < $this->lifetime * 60;
    }

    /**
     * Stores a cache entry, the time of the check is now.
     *
     * @param   string  $key   Cache key.
     * @param   string  $html  Converted HTML.
     * @param   string  $etag  ETag of the remote file ('' = none).
     *
     * @return  void
     */
    public function store(string $key, string $html, string $etag): void
    {
        $this->cache->store(json_encode(['html' => $html, 'etag' => $etag, 'checked' => time()]), $key);
    }
}
