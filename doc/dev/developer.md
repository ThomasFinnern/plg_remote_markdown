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
| `src/Helper/ConverterFactory.php` | Builds the league/commonmark converter (copy of the one in mod_remotemarkdown) |
| `vendor/` | league/commonmark and dependencies, installed by composer (`composer.json` in the repo root), committed |
| `src/Parsedown/Parsedown.php` | Former converter (erusev/parsedown), no longer used, to be removed |
| `language/en-GB/*.ini` | Plugin name and description |
| `changelog.xml` | Joomla changelog |

## Flow

```
onContentPrepare
 └─ RemoteMarkdown::replaceByRemoteMarkdown(Event)
     ├─ only site client, only com_content.article / .featured / .category
     ├─ loop over every "{...}" in $article->text
     │   └─ if content starts with "remotemarkdown:" (case-insensitive)
     │       ├─ extractUrlAndParameter()     "params>url" or "url"
     │       ├─ filter_var SANITIZE_URL + VALIDATE_URL
     │       ├─ file_get_contents(url)       (needs allow_url_fopen)
     │       ├─ mdLinks_rel2abs::relativeLinks2absolute($md, $url)
     │       ├─ markdownToHtml($md)          ConverterFactory defaults, '' on error
     │       └─ substr_replace placeholder by HTML (or by an error text)
     └─ $article->text = $text
```

The scan continues after the inserted HTML (`$offset = $start + strlen($html)`), so `{` inside the
generated HTML is not re-processed.

## Shortcode syntax

```
{remotemarkdown:https://example.com/docs/readme.md}
{remotemarkdown:param1;param2=x>https://example.com/docs/readme.md}
```

Optional parameters stand before the URL, separated by `>` (a character not allowed in URLs).
Parameters are parsed (`extractParameters()`) but not used yet.

## mdLinks_rel2abs (current task)

`relativeLinks2absolute(string $content, string $baseUrl): string`
– pure function, no Joomla, no I/O. Currently returns the input unchanged.
Requirements and roadmap: see `CLAUDE.md` and `doc/relative_linksInMd.md`.
Planned structure: walk the text, split into fenced / non-fenced sections, convert links only outside fences.

## Observations (not changed, for later)

- `protected const string MARKER` uses typed class constants → requires **PHP 8.3**, while the project states 8.1+.
- `extractParameters()`: condition `!count($param) > 0` is always false, and each entry is split by `;`
  again instead of `=` → result is always empty.
- `extractUrlAndParameter()`: `substr($userData, 0, $pos - 1)` drops the last character before `>`;
  `if ($pos)` ignores a separator at position 0.
- `mdLinks_rel2abs`: `rtrim($baseUrl, '/') . '/'` keeps the filename in the base
  (`.../docs/a.md/`), contrary to the RFC 3986 rule in `CLAUDE.md` (filename must be dropped).
- `file_get_contents()` has no timeout / error handling; a failing host may delay page rendering.
- Error placeholder text contains a literal `\n` (single-quoted string).
- Version mismatch: manifest `0.2.0.2`, changelog `0.2.1`.
- No caching of the remote file; it is fetched on every page view.
- No tests exist yet (PHPUnit planned).
