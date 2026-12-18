#!/usr/bin/env bash
# Exercise a real Composer root without the optional integrations or ddtrace.
set -euo pipefail
cd "$(dirname "$0")/.."
project="$(mktemp -d)"
trap 'rm -rf "$project"' EXIT
mkdir "$project/config" "$project/ini"
cp -r composer.json src "$project"
cd "$project"
composer update --no-dev --no-interaction --no-progress --no-scripts
for file in "$PHP_INI_DIR"/conf.d/*.ini; do
    case "$file" in
        *ddtrace*|*datadog*) continue ;;
    esac
    ln -s "$file" ini/
done
export PHP_INI_SCAN_DIR="$project/ini"
php -r '
require "vendor/autoload.php";
if (extension_loaded("ddtrace") || class_exists(Doctrine\ORM\EntityManager::class)
    || Ggiraud\DatadogToolkit\datadogTracedMethods() !== []) {
    throw new RuntimeException("Unexpected optional dependency or hook");
}
Ggiraud\DatadogToolkit\traceMethod(stdClass::class, "demo", "test");
if (count(Ggiraud\DatadogToolkit\datadogTracedMethods()) !== 1) {
    throw new RuntimeException("Missing registry without ddtrace");
}
'
