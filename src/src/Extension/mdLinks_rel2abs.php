<?php

namespace Finnern\Plugin\Content\RemoteMarkdown\Extension;

/**
 * Markdown links : exchange relative links with absolute links
 * for HTML representation outside
 *
 */
class mdLinks_rel2abs
{



    public static function relativeLinks2absolute(string $content, string $baseUrl): string
    {
	    $exchanged = $content;

        if ( ! empty($content) && ! empty($baseUrl))
        {

            $baseUrl = rtrim($baseUrl, '/') . '/';
        }

        return $exchanged;
    }


}
