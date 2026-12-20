@ECHO OFF
REM composer_install.bat
REM Installs the bundled libraries (league/commonmark ...) into src\vendor
REM as locked in composer.lock. Call before building the package.
REM --no-dev: no developer packages, -o: optimized autoloader

REM composer needs php in path
Call "%~dp0phpPath.bat"

pushd "%~dp0.."
ECHO Path: %cd%

ECHO --- composer install --no-dev -o
Call composer install --no-dev -o
popd
