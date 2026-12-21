---
name: build
description: Build the installable plg_content_remotemarkdown zip with the .buildPHP batches, with checks of bundled libraries, tests, changelog and zip content.
argument-hint: "[-d|-s|-f|-r|-m]"
disable-model-invocation: true
---

# Build the plg_content_remotemarkdown zip

Arguments: `$ARGUMENTS`. Argument 1 is the version mode (default `-d`). There is only one target: this plugin.

## Background

- `.buildPHP/build.bat` runs `pushd ..\..\buildExtension\src` (the sibling repo `d:\Entwickl\2026\_gitHub\buildExtension`) and calls
  `buildExtensionCmd.php -f ../../plg_remoteMarkdown/.buildPHP/build.tsk <option file>`.
  PHP is taken from `e:\wamp64\bin\php\php8.4.5\` if that exists, otherwise from `PATH`.
- `build.tsk` sets `/type=module` (the build tool's generic type, also used for plugins), `/srcRoot=../../plg_remoteMarkdown/src`,
  `/buildDir=../../plg_remoteMarkdown/.packages`, `/name=plg_content_remotemarkdown`, `/mani:isUpdateActCopyrightYear=true`.
- The build reads and updates the manifest `src/remotemarkdown.xml` and zips the files and folders listed in it
  (`src`, `services`, `language`, `vendor`, `changelog.xml`, `LICENSE`).
- `build__develop.bat`, `build__step.bat`, `build__fix.bat`, `build__release.bat` are wrappers for `build.bat -d|-s|-f|-r`.
- `src/vendor` (league/commonmark and dependencies) is committed and shipped as it is: the build does **not** run composer.
  `.buildPHP/composer_install.bat` (`composer install --no-dev -o`) refreshes it from `composer.lock`.
- `tests/` (PHPUnit, own `tests/composer.json` and `tests/vendor`) is not in the manifest and never part of the zip.

Version mode. The option files are in `..\buildExtension\src\options_version_tsk\`. Format `major.minor.patch.build`.

| Flag | Name | Change, for example from `0.3.0` | Option file | Typical use |
|---|---|---|---|---|
| `-d` | develop | no change (`0.3.0`) | `build_develop.opt` (empty) | rebuild for local testing |
| `-s` | step | `0.0.0.x` +1 → `0.3.0.1` | `build_step.opt` (`/isIncreaseBuild`) | developer step: reinstall with a different version |
| `-f` | fix | `0.0.x.0` +1, build reset → `0.3.1` | `build_fix.opt` (`/isBuildFix`) | bug-fix release |
| `-r` | release | `0.x.0.0` +1, lower parts reset → `0.4.0` | `build_release.opt` (`/isBuildRelease`) | feature release |
| `-m` | major | `x.0.0.0` +1, lower parts reset → `1.0.0` | `build_major.opt` (`/isIncreaseMajor`) | incompatible release |

The examples show the expected result. After the build, report the version the manifest really contains (step 4.2).
If the flag is not one of these, stop and say so.

**For `-f`, `-r` and `-m`, show the current version and the expected new version, and ask the user for confirmation
before you continue.** `-d` and `-s` need no confirmation.

Every mode, `-d` included, also updates `<creationDate>` and the copyright year in the manifest.

## 2. Checks before the build

1. `git status --short src/`. Mention uncommitted changes, they do not block the build.
2. Bundled libraries must match `composer.lock` and contain no dev packages. Compare the package names and versions of
   `composer.lock` (`packages`) with `src/vendor/composer/installed.json`, e.g.:
   ```bash
   php -r '$l=json_decode(file_get_contents("composer.lock"),true); $i=json_decode(file_get_contents("src/vendor/composer/installed.json"),true);
     $a=array_column($l["packages"],"version","name"); $b=array_column($i["packages"],"version","name"); ksort($a); ksort($b);
     echo $a===$b ? "vendor ok\n" : "vendor differs\n"; echo "dev: ", json_encode($i["dev"] ?? null), "\n";'
   ```
   (PHP: `export PATH="/e/wamp64/bin/php/php8.3.19:$PATH"` in bash.) If they differ or `dev` is `true`, **stop** and
   ask whether to run `.buildPHP\composer_install.bat` first.
   The module `..\mod_remoteMarkdown` bundles the same libraries; if its `composer.lock` has other versions, mention it
   (when both are installed, the first loaded autoloader wins).
3. Run the tests: `tests/vendor/bin/phpunit -c tests/phpunit.xml` (if `tests/vendor` is missing: `cd tests && composer install`).
   If a test fails, **stop** and report it.
4. Read `<version>` in `src/remotemarkdown.xml` and the topmost `<version>` in `src/changelog.xml`. If the changelog has
   no entry for the version being built (for `-f`/`-r`/`-m` the expected new one), warn the user (informational).
5. Note the newest file in `.packages/` (`ls -t .packages | head -1`).

## 3. Run the build

The batch uses relative paths, so it **must** run with `.buildPHP` as the working directory. Use PowerShell:

```powershell
cmd /c 'cd /d d:\Entwickl\2026\_gitHub\plg_remoteMarkdown\.buildPHP && .\build.bat <mode>'
```

Keep both the `cd /d` inside `cmd` and the `.\` prefix: `cmd` does not search the current folder for programs here
(`NoDefaultCurrentDirectoryInExePath`), so `build.bat` without `.\` fails with
"Der Befehl "build.bat" ist entweder falsch geschrieben oder konnte nicht gefunden werden".

The build takes a few seconds; use a timeout of about 5 minutes. If the output shows an error or `exit build...`,
stop and report the relevant lines.

## 4. Checks after the build

1. Name the new zip in `.packages/` (newer than the one from step 2.5) and its size. The name is
   `plg_content_remotemarkdown.<version>_<yyyymmdd>.zip`; a second build on the same day overwrites it or gets a
   suffix. If no new zip appeared, report that the build failed.
2. Check the zip content (e.g. with PHP `ZipArchive`): `remotemarkdown.xml`, `services/provider.php`,
   `src/Extension/RemoteMarkdown.php`, `src/Helper/*.php`, `language/en-GB/*.ini`, `vendor/autoload.php` and
   `vendor/league/commonmark/` must be in it; `tests/`, `phpunit`, `Parsedown`, `composer.json` must **not**.
   Report anything missing or unexpected.
3. Show `git diff src/remotemarkdown.xml` (version, creation date, copyright year). Check that the new version matches
   the expected result. If it doesn't, point out the difference.
4. For `-f`, `-r` and `-m` (a release): remind the user that `.update/remoteMarkdown_update.xml` needs an entry with the
   new version whose `downloadurl` is exactly
   `https://github.com/ThomasFinnern/plg_remote_markdown/releases/download/v<version>/<zip name>`, and that the zip must
   be attached under that name to the GitHub release `v<version>`. Offer to add the entry; do not change it unasked.
5. Summarize: old version → new version, zip name and size, files changed in `src/`.
6. After `-r` (release): **remind the user to check the new zip with the `/jed_checker` skill** before publishing it.
   After `-f`: mention that `/jed_checker` can be used as well (optional).

Do **not** commit and do not revert the manifest changes. Leave that to the user.
