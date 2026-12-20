# remoteMarkdown – Developer Description

Joomla 5 content plugin `plg_content_remotemarkdown`.
It replaces `{remotemarkdown:https://.../file.md}` in an article by the HTML of that remote Markdown file.

## Folder layout (`src/`)

| Path | Purpose |
|------|---------|
| `remotemarkdown.xml` | Manifest: group `content`, element `remotemarkdown`, namespace `Finnern\Plugin\Content\RemoteMarkdown` → `src/` |
| `services/provider.php` | DI service provider; creates `RemoteMarkdown` and sets the application |
| `src/Extension/RemoteMarkdown.php` | Plugin class, all Joomla related logic |
| `src/Extension/mdLinks_rel2abs.php` | Relative → absolute link conversion in Markdown (pure string function, work in progress) |
| `src/Helper/HtmlCache.php` | Cache of HTML + ETag, own group `plg_content_remotemarkdown`, key = raw URL + host + options |
| `src/Helper/RemoteFile.php` | Loads the remote file (URL checks, GitHub blob → raw, timeout, status) |
| `src/Helper/TagOptions.php` | Splits the tag text into URL and converter options (pure PHP) |
| `src/Helper/ConverterFactory.php` | Builds the league/commonmark converter (copy of the one in mod_remotemarkdown) |
| `vendor/` | league/commonmark and dependencies, installed by composer (`composer.json` in the repo root), committed |
| `language/en-GB/*.ini` | Plugin name and description |
| `changelog.xml` | Joomla changelog |

## Flow

```
onContentPrepare
 └─ RemoteMarkdown::replaceByRemoteMarkdown(Event)
     ├─ only site client, only com_content.article / .featured / .category
     ├─ loop over every "{...}" in $article->text
     │   └─ if content starts with "remotemarkdown:" (case-insensitive)
     │       ├─ tagToHtml()                  HTML or error message; with cache on:
     │       │   │                               fresh entry → stored HTML; stale → If-None-Match,
     │       │   │                               304 → stored HTML; errors never cached (HtmlCache)
     │       │   ├─ TagOptions::parse()          "options>url" or "url"
     │       │   ├─ RemoteFile::fetch()          GitHub blob → raw URL, http(s) only, HttpFactory + timeout,
     │       │   │                               status 200, not empty
     │       │   ├─ mdLinks_rel2abs::relativeLinks2absolute($md, $loadedUrl)
     │       │   ├─ markdownToHtml($md, $opts)   settings + tag options, html_input forced to escape
     │       │   └─ errorHtml()                  language key, details only in Joomla debug mode
     │       └─ substr_replace placeholder by the HTML
     └─ $article->text = $text
```

The scan continues after the inserted HTML (`$offset = $start + strlen($html)`), so `{` inside the
generated HTML is not re-processed.

## Shortcode syntax

```
{remotemarkdown:https://example.com/docs/readme.md}
{remotemarkdown:heading_offset=0;footnotes>https://example.com/docs/readme.md}
```

Optional converter options stand before the URL, separated by `>` (a character not allowed in URLs).
`Helper/TagOptions` (pure PHP) splits them (`;` between options, `=` value, bare name = 1) and keeps only
known names with valid values. `markdownToHtml()` merges: plugin settings → tag options → `html_input=escape` forced.

## mdLinks_rel2abs (current task)

`relativeLinks2absolute(string $content, string $baseUrl): string`
– pure function, no Joomla, no I/O. Currently returns the input unchanged.
Requirements and roadmap: see `CLAUDE.md` and `doc/relative_linksInMd.md`.
Planned structure: walk the text, split into fenced / non-fenced sections, convert links only outside fences.

## Observations (not changed, for later)

- `protected const string MARKER` uses typed class constants → requires **PHP 8.3**, while the project states 8.1+.
- `mdLinks_rel2abs`: `rtrim($baseUrl, '/') . '/'` keeps the filename in the base
  (`.../docs/a.md/`), contrary to the RFC 3986 rule in `CLAUDE.md` (filename must be dropped).
- Version mismatch: manifest `0.2.0.2`, changelog `0.2.1`.
- No tests exist yet (PHPUnit planned).
