---
name: install
description: Install the newest built plg_content_remotemarkdown zip from .packages onto a local Joomla 5 or 6 test site on E: (wamp64/www/joomla5x or joomla6x) with the Joomla CLI console, then check version and enabled state.
argument-hint: "[joomla5x|5x|5|joomla6x|6x|6] [zip-name-filter]"
disable-model-invocation: true
---

# Install the plugin zip on a local E: test site (CLI)

Arguments: `$ARGUMENTS`.
- Argument 1 is the **target site**: `joomla5x`, `5x` or `5` mean `E:\wamp64\www\joomla5x`; `joomla6x`, `6x` or `6`
  mean `E:\wamp64\www\joomla6x`. Default `joomla5x`.
- Argument 2 is an optional **zip-name filter** (substring, case-insensitive), e.g. `0.3.0`. Without it, the
  **newest** `plg_content_remotemarkdown*.zip` in `.packages` is used.

This installs on a **local test site only**. The plugin supports Joomla 5 and 6 (PHP 8.3+), so only
`E:\wamp64\www\joomla5x` and `E:\wamp64\www\joomla6x` are targets. Refuse any other site or path
(joomla3x/joomla4x are too old, joomla7x has no `cli\joomla.php`).

## Background

- Each target site has its own `<site>\cli\phpPath.bat`, which prepends a WAMP PHP to `PATH` and prints `php.exe -v`.
  That PATH lasts only inside the `cmd` process, so `phpPath.bat` and the `php.exe` call must run in the **same** `cmd /c`.
  In `cmd /c` a batch in the current folder is **not** found without `.\` (NoDefaultCurrentDirectoryInExePath):
  use `call .\phpPath.bat` from the `cli` folder.
- The Joomla console is `<site>\cli\joomla.php`; install with `extension:install --path="<zip>"`. The manifest is
  `method="upgrade"`, so a newer build installs over an existing one, keeping the plugin settings.
- `.packages` is a normal folder here: the path is `d:\Entwickl\2026\_gitHub\plg_remoteMarkdown\.packages\<zip>`.
- A **new** install leaves the plugin **disabled**. Joomla 6 has `extension:enable <id>`, Joomla 5 has no such command
  (enable it in the browser: System > Plugins > "Content - RemoteMarkdown").
- An upgrade copies the new files but does **not** delete files that only the old version had inside the folders
  (e.g. `src/Parsedown/` and the old file name `src/Extension/Remotemarkdown.php` from 0.2.x). They do no harm but stay
  on the site. For a clean test, `extension:remove <id>` first (this also deletes the plugin settings) — only when the
  user asks for it.
- The plugin works on the site only (`com_content` article, featured, category views); the CLI cannot show its output.

## 1. Resolve the target site

| Argument 1 | Site folder |
|---|---|
| (none), `5`, `5x`, `joomla5x` | `E:\wamp64\www\joomla5x` |
| `6`, `6x`, `joomla6x` | `E:\wamp64\www\joomla6x` |

If the argument is anything else, **stop** and say so. Verify `<site>\cli\joomla.php` and `<site>\cli\phpPath.bat` exist.

## 2. Pick the zip

```bash
# newest
ls -t .packages/plg_content_remotemarkdown*.zip | head -1
# newest matching a filter, e.g. 0.3.0
ls -t .packages/plg_content_remotemarkdown*0.3.0*.zip | head -1
```

Report the chosen zip (name, version and build date from the file name) and the target site. If nothing matches, stop.

## 3. Note the installed state

```powershell
cmd /c 'cd /d E:\wamp64\www\joomla5x\cli && call .\phpPath.bat >nul && php.exe joomla.php extension:list --type=plugin' | Select-String 'remotemarkdown|Extension ID'
```

Note whether the plugin is installed, its extension ID, version and enabled state.

## 4. Install

```powershell
cmd /c 'cd /d E:\wamp64\www\joomla5x\cli && call .\phpPath.bat >nul && php.exe joomla.php extension:install --path="d:\Entwickl\2026\_gitHub\plg_remoteMarkdown\.packages\<zip>"'
```

Replace the site folder and `<zip>`. Timeout about 2 minutes.

## 5. Check the result

- Success: `Extension installed successfully.`, exit code 0. Failure: `Unable to install extension` or a PHP error,
  non-zero exit. Common causes:
  - `php.exe` not found → the site's `phpPath.bat` points at a PHP folder that no longer exists; report it.
  - `tmp_path` invalid or not writable → `$tmp_path` in the site's `configuration.php` must exist and be writable.
  - Manifest error from the build → report the relevant output lines; do not retry blindly.
- Run step 3 again: the version must be the one of the zip.
- After an upgrade, list `<site>\plugins\content\remotemarkdown\src` and `...\src\Extension`: report leftovers of
  older versions (`Parsedown/`, `Remotemarkdown.php` in this exact case) that the zip does not contain.
- If the plugin is **disabled**:
  - Joomla 6: enable it with `php.exe joomla.php extension:enable <id>` (same `cmd /c` pattern) and list again.
  - Joomla 5: tell the user to enable it in System > Plugins.

Report: the target site, the zip installed (name → version), the CLI's success/failure line, extension ID and enabled
state, and leftover old files found. Do not commit anything.
