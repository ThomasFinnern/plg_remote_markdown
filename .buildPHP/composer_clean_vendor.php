<?php

/**
 * Removes development leftovers of the libraries from src/vendor (IDE and git helper files that
 * the JED Checker reports as "Leftover file detected"). Called by composer after install/update
 * (scripts post-install-cmd / post-update-cmd in composer.json), not part of the package.
 *
 * @package        remoteMarkdown
 * @author         Thomas Finnern <InsideTheMachine.de>
 * @copyright  (c) 2026 Thomas Finnern
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

// File names to remove anywhere below src/vendor
const LEFTOVER_NAMES = ['.phpstorm.meta.php', '.editorconfig', '.gitignore', '.gitattributes'];

$vendorDir = dirname(__DIR__) . '/src/vendor';

if (!is_dir($vendorDir)) {
    fwrite(STDERR, "composer_clean_vendor: no folder $vendorDir\n");
    exit(1);
}

$files = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($vendorDir, FilesystemIterator::SKIP_DOTS)
);

$count = 0;

foreach ($files as $file) {
    if ($file->isFile() && in_array($file->getFilename(), LEFTOVER_NAMES, true)) {
        unlink($file->getPathname());
        echo 'removed ' . substr($file->getPathname(), strlen($vendorDir) + 1) . "\n";
        $count++;
    }
}

echo "composer_clean_vendor: $count leftover file(s) removed\n";
