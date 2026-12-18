# ddtrace 1.x examples

## Write a tag and a measurement

Write string tags to `SpanData::$meta` and numeric measurements to `SpanData::$metrics`. Keep identifiers as strings and use the same types as existing queries.

```php
traceMethod(
    App\Media\ImportManager::class,
    'plan',
    'mediaImport',
    static function (DDTrace\SpanData $span, array $args): void {
        $span->meta['mediaImport.source'] = $args[0]->source->value;
        $span->metrics['mediaImport.itemCount'] = count($args[0]->items);
    },
);
```

## Bootstrap on 1.x

Keep the existing project bootstrap on 1.x. The toolkit requires a tracer upgrade first.

- In `datadog/helpers.php`, write `error.type`, `error.message` and root context through `$meta`.
- In `datadog/infrastructure/mcp.php`, read and write MCP context through `$meta`.

```php
$rootSpan = \DDTrace\root_span();
$toolName = $rootSpan?->meta['mcp.tool.name'] ?? null;
$span->meta['mcp.outcome'] = 'success';
```

Keep the existing hook registration, naming, resource and Symfony event filtering. For a tracer upgrade, follow [Upgrading ddtrace](upgrading.md).
