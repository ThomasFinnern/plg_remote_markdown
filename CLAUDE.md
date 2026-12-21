# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

Joomla 5 content plugin `plg_content_remotemarkdown` (PHP 8.3+, typed class constants are used).
It replaces `{remotemarkdown:https://.../file.md}` in an article with the HTML of that remote Markdown file.
Optional parameters go before the URL, separated by `>`: `{remotemarkdown:p1;p2=x>https://.../file.md}` (parsed, not used yet).

The fetch-and-render path in `src/src/Extension/RemoteMarkdown.php` works — change it only as part of a roadmap step below.
`doc/dev/developer.md` holds the detailed developer description (flow, folder layout, known bugs). Keep it up to date when the structure changes.

## Commands (Windows)

- Build installable zip: `.buildPHP\build.bat` (or `build__develop.bat` / `build__step.bat` / `build__fix.bat` / `build__release.bat` to bump the version).
  It depends on the sibling repo `..\buildExtension` (`buildExtensionCmd.php` with `.buildPHP/build.tsk`) and writes zips to `.packages/`.
- Code style: `.cleanPHP\_phpcs.bat <path>` (Joomla ruleset from a local joomla-cms checkout), auto-fix `_phpcbf.bat`, static analysis `_phpstan.bat <path>`.
  These use the globally installed Composer tools in `%APPDATA%\Composer\vendor\bin` and default to another project's path — always pass this repo's path.
- Libraries: `.buildPHP\composer_install.bat` (`composer install --no-dev -o` into `src/vendor`, committed). Composer needs PHP on PATH (`e:\wamp64\bin\php\php8.3.19`).
  After install/update composer runs `.buildPHP/composer_clean_vendor.php`, which removes IDE/git leftovers
  (`.phpstorm.meta.php`, `.editorconfig`, `.gitignore`, `.gitattributes`) that the JED Checker reports.
- Syntax check only: `php -l src/src/Extension/<file>.php`.
- Tests (PHPUnit 12, separate `tests/composer.json`, its `tests/vendor` is not committed and never part of the package;
  never add dev packages to the root `composer.json`, its vendor dir `src/vendor` is shipped):
  - once: `cd tests && composer install`
  - all: `tests/vendor/bin/phpunit -c tests/phpunit.xml`
  - one class / test: `tests/vendor/bin/phpunit -c tests/phpunit.xml --filter TagOptionsTest` (or `--filter testToRawUrl`)
  - `tests/bootstrap.php` defines `_JEXEC` and autoloads `src/src`, so only classes without Joomla calls are testable
    (`TagOptions`, `ConverterFactory` with real joomla/registry, URL checks of `RemoteFile`). `HtmlCache` and the plugin
    class need Joomla and have no unit tests.

## Architecture

- `src/` is the installable plugin. Manifest `src/remotemarkdown.xml` maps namespace `Finnern\Plugin\Content\RemoteMarkdown` → `src/src/`.
- `src/services/provider.php` creates the plugin via DI.
- `RemoteMarkdown::replaceByRemoteMarkdown()` (on `onContentPrepare`, site client, `com_content.article|featured|category` only) scans `{...}` placeholders,
  loads the file with `Helper/RemoteFile` (Joomla `HttpFactory`), converts with league/commonmark (relative links are not converted yet, step 7)
  (converter built by `src/src/Helper/ConverterFactory.php`, a copy of the module's; keep both in step) and substitutes the HTML.
  `src/vendor/` is third party — don't edit.
  Scanning resumes after the inserted HTML so `{` inside generated HTML is not re-processed.
- `testData/` holds small fixtures; `testData/relative/` is a tree of `.md` files that link to each other relatively (see its `readme.md`).

## Current task: switch to the library of the sister project `..\mod_remoteMarkdown`

The sister project is a Joomla 6 site module doing the same job. Read it, never change it from here.
It uses **league/commonmark** (`composer.json`, vendor-dir `src/vendor`, committed to git, `.buildPHP/composer_install.bat`),
builds the converter in `src/src/Helper/ConverterFactory.php` (safe defaults: raw HTML escaped, unsafe links blocked,
GFM, heading ids, heading offset, footnotes, external links, Bootstrap classes) and fetches/caches in
`src/src/Helper/RemoteMarkdownHelper.php` (Joomla `HttpFactory`, timeout, ETag cache, debug-only error details).
It plans to rewrite relative links in the commonmark document tree (its roadmap step 7), not by string replacement.

### Decisions
- A. Own copy of the libraries in `src/vendor` (committed to git). Keep `composer.lock` in step with the module:
  if module and plugin are both installed, the first loaded autoloader wins.
- C. Joomla 5 and 6 (manifest `version="5.0"`; use only APIs available in both). PHP 8.3+.
- E. Raw HTML in markdown is always escaped: no setting, no tag option (`RemoteMarkdown::HTML_INPUT` forces it).
- D. Converter options: plugin settings (same names/defaults as the module, without `html_input`), overridable per tag
  `{remotemarkdown:heading_offset=0;footnotes>url}` (`;` between options, `=` value, bare name = 1); only known option names.

### Open decisions (ask before the step that needs them)
- B. Relative links: keep the string approach in `mdLinks_rel2abs` **or** switch to a commonmark `DocumentParsedEvent`
  listener like the module plans (no fence/inline-code parsing needed, shared with the module).

### Roadmap (one step at a time)
1. [x] Composer setup like the module: `composer.json` (league/commonmark ^2.7, vendor-dir `src/vendor`, platform php 8.3),
       `composer_install.bat`, `vendor` folder in manifest, `require_once` of `vendor/autoload.php` in `services/provider.php`.
2. [x] Converter factory: port `ConverterFactory` into the plugin namespace with fixed defaults; replace Parsedown call
       in `replaceByRemoteMarkdown()`; keep the placeholder scan unchanged.
3. [x] Remove bundled `src/src/Parsedown/`, update README (Parsedown → commonmark, GFM now supported) and third-party licenses.
4. [ ] Converter options:
   a. [x] plugin settings in the manifest + language strings, passed to the factory
   b. [x] tag options overriding the settings; fix `extractParameters()` / `extractUrlAndParameter()`; syntax in README
5. [x] Fetch like the module: `HttpFactory`, timeout, status/empty checks, GitHub blob → raw URL, error text via language keys,
       details only in debug mode (replaces `file_get_contents` and the literal `\n` error text).
6. [x] Caching with ETag like the module (own cache group `plg_content_remotemarkdown`).
7. [ ] Relative links — **postponed by the owner, do not work on it until asked** (needs B): either finish
       `mdLinks_rel2abs` (rules below) or add a commonmark document-tree listener like the module plans.
       The unfinished stub `src/src/Extension/mdLinks_rel2abs.php` was removed (JED Checker: no GPL header, no `_JEXEC`);
       the string approach would re-create it (as a helper class with those headers).
8. [x] Clean-ups from `doc/dev/developer.md`: `Remotemarkdown.php` → `RemoteMarkdown.php`, missing `install.php` in manifest,
       manifest/changelog version mismatch; changelog entries; build.
9. [x] PHPUnit for the pure parts: `TagOptions`, `ConverterFactory`, URL handling of `RemoteFile` (relative links: with step 7).

### Relative-link rules (string approach, step 7)

`mdLinks_rel2abs::relativeLinks2absolute(string $content, string $baseUrl): string` — pure string in, string out: no Joomla, no HTTP, no file access.
Background notes: `doc/relative_linksInMd.md`.

Algorithm: repeat — find the start of a fence, collect the text before it, convert relative links in that text, append; then append the fenced section unchanged.

Conversion rules:
- Resolve against the base URL per RFC 3986. The base is the file's URL, so its filename is dropped
  (`https://x.org/docs/a.md` + `img/b.png` → `https://x.org/docs/img/b.png`). Handle `./`, `../`, `/root-relative`, query strings, fragments.
- Leave unchanged: absolute URLs (any scheme), `//protocol-relative`, `mailto:`, `tel:`, `data:`, pure anchors (`#section`).
- Convert inline links `[text](url "title")`, images `![alt](url)`, reference definitions `[id]: url "title"`. Support `<url>` form and balanced parentheses in URLs.
- Keep link text, titles and all other text byte-for-byte unchanged.
- Do not touch code: fenced blocks (``` and ~~~, length ≥ 3, indented up to 3 spaces, closing fence must match the opening one, an unclosed fence runs to the end)
  and inline code (single and multi-backtick spans).
- Indented (4-space) code blocks are out of scope; note this as a known limitation in a comment.

## Working method

- Work in small steps: do ONE step, then stop. Don't implement later steps in advance or refactor unrelated code.
- Before changing multiple files or the structure, explain the plan briefly and wait.
- Write PHPUnit tests first or together with the code, run them and show the result; add/update a test for each new behavior.
- Keep classes small: private helper methods, type declarations, short docblocks, one class per file. No external libraries without approval.
- Don't add unrequested features; list ideas at the end instead. If a requirement is unclear, ask.
- Code style: 4-space indent for PHP/XML, LF line endings (`.editorconfig`); Joomla coding standard.
