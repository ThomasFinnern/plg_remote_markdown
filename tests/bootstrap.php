<?php

/**
 * PHPUnit bootstrap: the pure helper classes are tested without Joomla.
 *
 * - tests/vendor: PHPUnit and joomla/registry (test-only, see tests/composer.json)
 * - src/vendor:   league/commonmark as bundled with the plugin
 * - plugin classes of namespace Finnern\Plugin\Content\RemoteMarkdown are loaded from src/src
 */

// The plugin files stop without it
\define('_JEXEC', 1);

require __DIR__ . '/vendor/autoload.php';
require \dirname(__DIR__) . '/src/vendor/autoload.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'Finnern\\Plugin\\Content\\RemoteMarkdown\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $file = \dirname(__DIR__) . '/src/src/' . str_replace('\\', '/', substr($class, \strlen($prefix))) . '.php';

    if (is_file($file)) {
        require $file;
    }
});
