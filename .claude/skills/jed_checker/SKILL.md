---
name: jed_checker
description: Check the newest built extension zip with the JED Checker component on a local Joomla site (jed_checker5x for Joomla 5, jed_checker6x for Joomla 6+) via Cypress, then report errors, warnings and infos for discussion and fixing. Use after a release build (build -r), sometimes after build -f.
argument-hint: "[5|6|jed_checker5x|jed_checker6x] [zip-name-filter]"
disable-model-invocation: true
---

# Check the extension zip with the JED Checker

Arguments: `$ARGUMENTS`.
- Argument 1 is the **site**: `5`, `5x`, `jed_checker5x` → `http://localhost/jed_checker5x`, Joomla 5 (default);
  `6`, `6x`, `jed_checker6x` → `http://localhost/jed_checker6x`, Joomla 6 and later. Any other value: stop and say so.
  This plugin supports Joomla 5 and 6, so a release should be checked on both sites.
- Argument 2 is an optional **zip-name filter** (substring), e.g. `0.3.0`. Without it the **newest** `*.zip` in
  `.packages` is used.

The JED Checker (`com_jedchecker`) checks an extension package for problems that would block its listing in the
Joomla Extensions Directory (JED). The goal is to find and then fix them; this skill only runs the check and reports.

## Background

- Site folders: `E:\wamp64\www\jed_checker5x`, `E:\wamp64\www\jed_checker6x`. The component is
  `<site>\administrator\components\com_jedchecker`. Page:
  `http://localhost/<site>/administrator/index.php?option=com_jedchecker`.
- The page has two states:
  1. Card "JED Checker" with a file input `#extension` and the button `#extension-upload` (Submit).
  2. After an upload: toolbar buttons **Check** (`joomla-toolbar-button[task="check"]`) and **Clear**
     (`[task="uploads.clear"]`, resets to state 1). If Clear is there on opening, it is clicked first.
- Check fetches one AJAX request per rule. Each rule line in "JED Checker Results" shows a spinner until done, then
  badges: red `bg-danger` = errors, orange `bg-warning` = warnings, grey `bg-secondary` = compatibility notes,
  blue `bg-info` = infos, green ✓ `bg-success` = passed. Clicking a line shows its details: these are already in the
  page (`#police-check-result-<rule>`, one `.alert-*` per finding), so the script reads them without clicking.
- The browser automation is Cypress (installed globally, `cypress run`, Electron headless). The project is
  `.claude/skills/jed_checker/cypress/` (`cypress.config.js`, `jed_checker.cy.js`); no npm install needed.
  The spec drags and drops the zip onto the input (`selectFile(..., { action: 'drag-drop' })`), submits, clicks Check,
  waits until no spinner is left (max 5 min), and writes the result.
- Login: Cypress starts its own browser without the user's session, so Joomla shows the administrator login.
  The spec logs in with the Windows environment variables `CYPRESS_JED_USER` and `CYPRESS_JED_PASSWORD`, set once
  by the user as **user or system** variables (Cypress reads `CYPRESS_*` variables as `Cypress.env('JED_USER')` ...).
  The same account is used on both sites. Never ask for, print, log or store the values. New or changed variables
  reach only processes started later, so step 2 reads them from the user environment, else from the system
  (Machine) environment, for the Cypress process.
- Results go to `.packages/jed_checker/<site>/` (ignored by git), one folder per site because both sites name the
  files after the zip: `<zip name>.json`, and the screenshots in the subfolder `jed_checker.cy.js/` (Cypress names
  it after the spec): `<zip name>.png` (full page), or `... (failed).png` when the test failed.
  On `jed_checker6x` the finding texts carry the absolute path of the unzipped file under
  `<site>\tmp\jed_checker_<id>\unzipped\<zip>\`; `jed_checker5x` shows paths relative to the zip root.
  JSON `status`: `ok`, `login` (login page, no credentials in the environment), `login_failed` (credentials given,
  still the login page; Joomla messages included), `not_installed` (no JED Checker page),
  `upload_failed` (no Check button after the upload; Joomla messages included). For `ok`, `rules` holds per rule:
  `rule`, `title`, `errors`, `warnings`, `compat`, `info` (badge numbers as text, '' = none), `success`, `details`
  (`type` danger/warning/secondary/info/success + `text`), `other` (text outside alerts, e.g. a failed request).

## 1. Resolve site and zip

1. Map argument 1 to the site. Check that `E:\wamp64\www\<site>` exists; if not, stop and say so.
2. Check that `E:\wamp64\www\<site>\administrator\components\com_jedchecker` exists. If not, tell the user that the
   JED Checker is not installed on that site, and stop.
3. Pick the zip: `ls -t .packages/*.zip | head -1` (with a filter: `ls -t .packages/*<filter>*.zip | head -1`).
   Report the zip name and the site.

## 2. Run the check

With PowerShell (forward slashes in the Cypress arguments; `<repo>` = absolute repo path, e.g.
`D:/Entwickl/2026/_gitHub/plg_remoteMarkdown`). The credentials are copied from the user environment, else from
the system environment, into this process only; their values are never shown:

```powershell
$out = '<repo>/.packages/jed_checker/<site>'
New-Item -ItemType Directory -Force $out | Out-Null
foreach ($n in 'CYPRESS_JED_USER','CYPRESS_JED_PASSWORD') {
    $v = [Environment]::GetEnvironmentVariable($n, 'User')
    if (-not $v) { $v = [Environment]::GetEnvironmentVariable($n, 'Machine') }
    if ($v) { Set-Item "env:$n" $v }
}
cypress run --project '<repo>/.claude/skills/jed_checker/cypress' --browser electron `
  --config "screenshotsFolder=$out" `
  --env "site=<site>,zip=<repo>/.packages/<zip>,outDir=$out"
```

Timeout about 10 minutes. A failing Cypress test leaves a failure screenshot in `<out>/jed_checker.cy.js/`; report
the error lines. A failure within about a second, without a result JSON, usually means the web server (wamp) is not
running (`ECONNREFUSED` in the output): ask the user to start it.

## 3. Evaluate

Read `.packages/jed_checker/<site>/<zip>.json`:
- `login`: the site shows the login page and `CYPRESS_JED_USER` / `CYPRESS_JED_PASSWORD` are not set (neither as
  user nor as system variables). Tell the user to set them once (`setx CYPRESS_JED_USER <name>`,
  `setx CYPRESS_JED_PASSWORD <password>` in their own terminal, not in this chat), and stop.
- `login_failed`: credentials were given but the login page came back; report the Joomla messages, and stop.
- `not_installed`: tell the user that the JED Checker page was not found on that site (page title included), and stop.
- `upload_failed`: report the Joomla messages, and stop.
- `ok`: report a table, one row per rule: title, errors, warnings, compat, info, ✓. Then list every finding of type
  `danger`, `warning` (and `secondary`) with its text, grouped by rule; summarize `info` shortly. Mention `other` texts.
  Look at the screenshot `jed_checker.cy.js/<zip>.png` if the JSON looks incomplete.
  After checks on both sites, compare them in one table (jed_checker6x has extra rules, e.g. "PHP Compatibility",
  "Security Issues").

Then discuss the findings with the user: explain each error/warning, say which file of the repo it concerns, and
propose fixes. **Do not change any file before the user decides.**
