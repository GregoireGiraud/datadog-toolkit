#!/usr/bin/env bash
set -euo pipefail
cd "$(mktemp -d)"
cp -r /app/{composer.json,src,tests,plugin,phpstan.dist.neon} .
composer validate --strict
flags=()
if [[ $1 == lowest ]]; then flags+=(--prefer-lowest --prefer-stable); fi
composer update --no-interaction --no-progress "${flags[@]}"
composer check-platform-reqs
composer audit
php -r 'foreach (glob("plugin/*.json") as $file) json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);'
bash tests/check-bootstrap.sh
DD_TRACE_ENABLED=1 DD_TRACE_CLI_ENABLED=1 DD_TRACE_AUTO_FLUSH_ENABLED=0 vendor/bin/phpunit --no-configuration tests
if [[ $1 == highest ]]; then
    vendor/bin/phpstan analyse --no-progress
    bash tests/check-minimal.sh
fi
