#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
# Run each configuration in a fresh process with a private config directory.
project="$(mktemp -d)"
trap 'rm -rf "$project"' EXIT
mkdir "$project/config"
cp -r composer.json src "$project"
cp -r vendor/composer "$project/vendor-composer"
mkdir "$project/vendor"
mv "$project/vendor-composer" "$project/vendor/composer"
cp vendor/autoload.php "$project/vendor"
for dir in vendor/*; do
    if [[ -d "$dir" && "$dir" != vendor/composer ]]; then
        ln -s "$PWD/$dir" "$project/vendor/"
    fi
done
cd "$project"
for config in '[]' '["enabled" => false]' '["integrations" => ["doctrine" => false]]'; do
    printf '<?php return %s;\n' "$config" > config/datadog.php
    php -r '
    require "vendor/autoload.php";
    $config = require "config/datadog.php";
    $methods = Ggiraud\DatadogToolkit\datadogTracedMethods();
    if (class_exists(Doctrine\ORM\EntityManager::class, false)
        || (bool) $methods !== ($config["enabled"] ?? true)
        || in_array([Doctrine\ORM\EntityManagerInterface::class, "flush"], $methods, true)
            !== (($config["enabled"] ?? true) && ($config["integrations"]["doctrine"] ?? true))) {
        throw new RuntimeException("Invalid early registration");
    }'
done
