# Plugin remote Markdown

```plg_content_remotemarkdown```

### Joomla plugin displaying remote Markdown files linked in an article.
This Joomla! plugin will replace a 'link marker' to a *.md file in an article.
with text created by the Markdown file conversion to Html.
The 'link marker' can be written into any article in the form ```{remotemarkdown:http://.../...md}```

The idea is to create user documentation in Markdown on GitHub and show it on a Joomla website.

The plugin uses [league/commonmark](https://github.com/thephpleague/commonmark) to convert the *.md file
(same library as the sister project mod_remotemarkdown). Github flavoured Markdown (tables, task lists,
strikethrough, autolinks) is supported.

**State: Basic working example** (No fringes)

## Usage:

* Install plugin
* Activate plugin
* Add following text to an article "{remotemarkdown:\<http: file-url\>}"

The URL must start with http:// or https://. A GitHub file page URL
(`https://github.com/user/repo/blob/main/docs/readme.md`) is changed to the raw file automatically.
The setting Timeout (1 to 60 seconds, default 10) limits the wait for the remote server.
If the file can't be loaded or converted, a short message is shown instead; technical details
(URL, HTTP status, error text) are added only when Joomla debug mode is on.

## Example plugin parameter definitions:
```
{remotemarkdown:http://127.0.0.1/readme.md}
{remotemarkdown:https://github.com/ThomasFinnern/plg_remote_markdown/raw/refs/heads/master/README.md}
{remotemarkdown:https://github.com/ThomasFinnern/plg_remote_markdown/blob/master/README.md}
```

## Options in the tag

The converter options are set in the plugin settings. A single tag can override them,
written before the URL and separated from it by `>`:

```
{remotemarkdown:heading_offset=0;footnotes;soft_break=br>https://example.com/docs/readme.md}
```

* Options are separated by `;`, a value follows `=`, a name alone means on.
* On/off options accept `1/0`, `yes/no`, `true/false`, `on/off`.
* Unknown names and invalid values are ignored, the plugin setting applies then.

| Option | Values | Setting |
|---|---|---|
| `markdown_flavor` | `gfm`, `commonmark` | Markdown Flavour |
| `soft_break` | `newline`, `br` | Single Line Break |
| `heading_offset` | `0` … `5` | Heading Offset |
| `heading_anchors` | on/off | Heading IDs |
| `footnotes` | on/off | Footnotes |
| `external_new_window` | on/off | External Links in New Tab |
| `external_nofollow` | on/off | External Links nofollow |
| `bootstrap_classes` | on/off | Bootstrap Classes |

Raw HTML handling is no option: it is always escaped.

## Attention:

* Raw HTML inside the Markdown file is escaped (shown as text), unsafe links (javascript: ...) are blocked.
* Headings are shifted down one level by default (`#` → `<h2>`), as the article title is the `<h1>` (setting Heading Offset).

## Caching

With the setting Cache on (default), the converted HTML is stored, so the remote file is not
loaded on every page view. Within the Cache Time (default 60 minutes) the stored HTML is used.
After it, the remote server is asked whether the file has changed (ETag, If-None-Match); it is
loaded and converted again only if it has. Error messages are never cached.
Each URL with its options has its own entry. The cache works independently of the global caching
setting; clear it in System > Clear Cache, group `plg_content_remotemarkdown`.

## Third-party libraries

Bundled in `src/vendor`, each with its license file:

| Library | License |
|---|---|
| [league/commonmark](https://github.com/thephpleague/commonmark) | BSD-3-Clause |
| [league/config](https://github.com/thephpleague/config) | BSD-3-Clause |
| [nette/schema](https://github.com/nette/schema), [nette/utils](https://github.com/nette/utils) | BSD-3-Clause or GPL-2.0 or GPL-3.0 |
| [dflydev/dot-access-data](https://github.com/dflydev/dflydev-dot-access-data) | MIT |
| [psr/event-dispatcher](https://github.com/php-fig/event-dispatcher) | MIT |
| [symfony/deprecation-contracts](https://github.com/symfony/deprecation-contracts) | MIT |
| [symfony/polyfill-php80](https://github.com/symfony/polyfill-php80) | MIT |

All are compatible with the GPL-2.0-or-later license of this plugin.
