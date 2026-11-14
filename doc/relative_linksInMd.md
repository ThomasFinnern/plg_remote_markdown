## Relative links in markdown content

* Url `[Link Text](URL 'Title Text')`
* Email Address `[support team](mailto:support@xyz.com 'Get help')`
* Automatic URL ``
*  ``
*  ``
*  ``

### appendix '?' on markdown url

Todo:

* ? [test](https://xyz.com/test.md?download=1)
* ? pure [download](?download=1)

---------------------------------------

Examples with $baseUrl = 'https://example.com/docs':

Markdown	Result
[a](page.md)	[a](https://example.com/docs/page.md)
![img](./img/x.png "T")	![img](https://example.com/docs/img/x.png "T")
[b](/other/page)	[b](https://example.com/other/page)
[c](https://foo.com), [d](#top), [e](mailto:a@b.de)	unchanged
[ref]: sub/file.md	[ref]: https://example.com/docs/sub/file.md

Limitations:

../ segments are not normalized. They get appended to the base URL as-is, so tell me if you need proper path resolution (a small loop over the path segments would do it).
Links inside fenced code blocks are also converted. If that matters, split the text on code fences first and only process the parts outside them.
URLs containing unescaped ) are cut at the first parenthesis.

----------------------------------------------
Examples with $baseUrl = 'https://example.com/docs/guide':

Markdown	Result
[a](page.md)	https://example.com/docs/guide/page.md
[b](../intro.md#top)	https://example.com/docs/intro.md#top
[c](./a/../b/x.png)	https://example.com/docs/guide/b/x.png
[d](../../../../x)	https://example.com/x (stops at root)
[e](/other/../page)	https://example.com/page
Link inside a ``` block	unchanged

Remaining limitations:

Links inside inline code (`[a](b.md)`) are still converted. Only fenced blocks are protected.
Indented code blocks (4 spaces) are not detected.
URLs containing an unescaped ) are cut at the first parenthesis.



