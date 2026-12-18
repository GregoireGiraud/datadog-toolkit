# Datadog Toolkit

Symfony 8.1+ instrumentation for PHP 8.5+ and ddtrace 2.x. It adds application spans and context alongside the native tracer. It does not install an agent or require framework integrations you do not use.

## Install

Until Packagist indexes the release, run these commands from your Symfony project.

```sh
composer config repositories.datadog-toolkit vcs https://github.com/GregoireGiraud/datadog-toolkit
composer require 'ggiraud/datadog-toolkit:^0.1'
```

Register `Ggiraud\DatadogToolkit\DatadogToolkitBundle` in Symfony's bundles list.

Composer loads the helpers and registers available integrations before the kernel starts. The bundle configures HTTP filtering and security listeners. Both read the same optional `config/datadog.php` in the Composer project root. Return a plain array. Symfony's dotenv loader and container are not available yet. Rebuild the Symfony cache and restart persistent processes after changes.

## Configuration

This example illustrates overrides. Omit the file for automatic instrumentation with argument capture and string labels off.

```php
<?php

return [
    'enabled' => true,
    'integrations' => ['serializer' => false],
    'mcp' => [
        'capture_arguments' => ['get_score'],
        'exclude' => ['private_tool'],
        'redact' => ['email'],
        'max_length' => 4096,
    ],
    'entities' => [
        'labels' => false,
        'classes' => [
            App\Entity\Score::class => ['label' => true],
            App\Entity\Secret::class => ['enabled' => false],
        ],
    ],
    'noise' => ['paths' => ['/health'], 'routes' => ['_wdt']],
];
```

- Integration keys are `doctrine`, `auditor`, `symfony` (forms, validation, voters and access tokens), `serializer`, `apiPlatform`, `easyAdmin`, `mcp`, `noise`, `user` and `impersonation`. Disable an integration as a whole. Global disablement leaves native ddtrace instrumentation under the tracer's control.
- Doctrine measures scheduled inserts, updates and deletes after onFlush listeners. Counts exclude collections. They survive a later rollback and are absent if the snapshot was never reached. Only results of more than 100 entries retain a span: `AbstractQuery::execute` (`doctrine.query`, `doctrine.resultCount`), hydrateAll (`doctrine.hydrateAll`, top-level arrays only, `doctrine.hydratedCount`) and the Doctrine `Paginator` page (`doctrine.paginator.iterate`, `doctrine.pageSize`). Counts can differ from the SQL row count after joins. API Platform keeps the COUNT behind `hydra:totalItems` as `apiPlatform.paginator.getTotalItems` with `apiPlatform.totalItems`, for the first call of each paginator only. Serializer recursion is disabled.
- MCP capture accepts true for all tools or a list of exact names. Exclusions win. Sensitive field names are matched recursively ignoring case and punctuation. Additional patterns extend the built-in password, passwd, secret, token, authorization, cookie, API key and credential filters. Bounding after masking cannot anonymize free text. Avoid sending confidential arguments.
- Entity context uses the first eligible item. Users and uninitialized proxies are skipped. Explicit metadata takes precedence over string conversion. Keep keys stable and values small. Text is bounded to 200 display columns. Per-class label settings override the global switch.
- The noise filter suppresses selected event and voter spans while retaining useful children. It requests native sampling rejection on successful GET/HEAD infrastructure responses at kernel termination. Route and path lists replace their respective defaults. Symfony development assets are recognized by their response header.
- With Symfony Security, implement `DatadogUserInterface` on users to supply explicit metadata. The security identifier and original impersonator stay local to the trace. Impersonation logs use the `impersonation` channel and internal getId values. Keep permissions and log routing in the application. No general log processor is installed.

## Public API and business hooks

Public entry points in `Ggiraud\DatadogToolkit` follow SemVer. They include the bundle and options above, `DatadogMetadataInterface::getDatadogMetadata(): array` (string keys, scalar or null values, reserved id and class), its user specialization, and these functions.

- `traceMethod`, `datadogTraceMethod`, `datadogTracedMethods`
- `setDatadogOperation`, `setDatadogResource`, `setDatadogError`, `boundedDatadogValue`
- `setDatadogRootContext`, `setDatadogRootError`, `setDatadogEntityRootContext` (pass `override: true` to replace all previous entity keys)

Register business hooks through the application's Composer autoload.files. The registry remains available without ddtrace. Avoid registering both an interface and its implementation.

```php
use function Ggiraud\DatadogToolkit\traceMethod;

traceMethod(App\Import\Planner::class, 'plan', 'import');
```

See the [agent plugin](plugin/README.md) for naming, enrichment and upgrade guidance.

## Verification

Run `make check` with Docker Compose to test both dependency resolutions.
See [Contributing](CONTRIBUTING.md) and [Security](SECURITY.md).

This independent project is not affiliated with Datadog. Licensed under [MIT](LICENSE).
