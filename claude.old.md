## Project
Joomla 5 plugin (PHP 8.3+). Source is in `src/`, test data in `testData/` (little data, add small fixtures when needed).
The plugin already fetches a Markdown file by URL and renders it as HTML. That code works, do not change it unless I ask.
There is a `doc/` folder where a summary can be added or improved.

## Current task
@src\src\Extension\mdLinks_rel2abs.php is the file to be improved. The single function does contain the code entry and is otherwise bare. 

- Input: Markdown text (string) and the base URL (string) of the first Markdown file.
- Output: Markdown text (string) with relative links converted to absolute links.
- No Joomla dependencies, no HTTP calls, no file access. Pure string in, string out.

Repeat following: Search for start of fence. Collect text until fence. Call function to exchange relative links for collection and add 
'exchanged' text to previous. Add fenced section to 'exchanged text.

## Conventions
- Type hints on all functions, short docstrings.
- Keep functions small and pure where possible; no global state.
- All tunable values live in `config.py`, not hardcoded.
- Try to keep objects in separate py files

## Rules for the conversion
- Resolve relative URLs against the base URL per RFC 3986. The base is the file's URL, so its filename is dropped
  (`https://x.org/docs/a.md` + `img/b.png` -> `https://x.org/docs/img/b.png`).
- Handle `./`, `../`, `/root-relative`, query strings and fragments.
- Leave unchanged: absolute URLs (any scheme), `//protocol-relative`, `mailto:`, `tel:`, `data:`, and pure anchors (`#section`).
- Convert inline links `[text](url "title")`, images `![alt](url)`, and reference definitions `[id]: url "title"`.
- Keep link text, titles and all other text byte-for-byte unchanged.
- Support `<url>` form and balanced parentheses in URLs.
- Do NOT touch code:
  - fenced blocks (``` and ~~~, fences may be longer than 3 characters, may be indented up to 3 spaces,
    closing fence must match the opening one; an unclosed fence runs to the end of the text)
  - inline code (`` ` `` and multi-backtick spans like ``` `` code `` ```)
- Indented code blocks (4 spaces) are out of scope for now. Note it as a known limitation in a comment.

## Working method

- I build this in small steps. Do ONE step at a time, then stop.
- Do not implement later steps in advance or refactor unrelated code.
- Before changing multiple files or the structure, explain the plan briefly and wait.
- Write tests first or together with the code (PHPUnit). Run the tests and show the result.
- Don't add features I didn't ask for; list ideas at the end instead.
- Add or update a test for each new behavior.
- Keep the class small and readable: private helper methods, type declarations, short docblocks, no external libraries
  unless I approve.
- If a requirement is unclear or a decision is needed, ask instead of guessing.

## Roadmap
1. [ ] Improve testfiles in folder testData\relative following the instuction in @testData\relative\readme.md 
2. [ ] Create a test file with relative links outside and inside fenced sections 
3. [ ] Create code for going through the text, detecting fenced sections, calling function replaceRelatives (...) 
       but no code in sub function beside returning it, adding results up so i have a working example. 
4. [ ] tell me how to . 


## Current step
Step 1.


