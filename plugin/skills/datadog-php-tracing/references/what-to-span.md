# What to span

## The test

Span an operation when its duration or its failure is worth looking at on its own. In practice this is a longer process in
a relevant functional domain. When the trace already shows it clearly, through an automatic span or an existing parent,
add nothing.

## Usually worth a span

- Orchestrating entry points of managers and services: import, generate, synchronize, recommend.
- Bridge or repository methods that aggregate several queries or calls.
- Named outbound business calls, when the business name says more than the transport span (`app.http.*`).
- CPU-heavy or file-heavy work: PDF extraction, audio generation, CSV import.
- Batch chunks, one span per chunk.
- Framework extension points, through infrastructure hooks: API Platform providers and processors, voters, validators.

## No span

- Getters, setters, and entity methods.
- Mapping, DTO, and normalization helpers.
- Items inside a loop: record counts on the parent instead.
- Operations already covered by automatic instrumentation: SQL (PDO), HTTP transport (curl, Guzzle), Twig, Messenger handling, kernel events.
- Thin wrappers that only delegate to one traced method.
- Both an interface method and its implementer: keep one.
- Single-query repository finders: the PDO span is enough.

## Child spans

Add a child wherever something meaningful changes inside the parent: a new phase, a distinct cost, or a distinct failure
mode. There is no fixed limit; each child passes the same test.

When deciding, also flag the few high-level entry points that must stay visible past the span limit, and the rare
self-delegating chains that need recursion; see [Recursion and span limit](hooks.md#recursion-and-span-limit).

## Application code

Hooks stay in `datadog/`. When the part to measure is a block inside a method, extract a method or a service and hook it:
the need for a span often reveals a missing method.

Direct spans in application code are reserved for chunked batches where extraction would hurt readability:

```php
$span = \function_exists('DDTrace\start_span') ? \DDTrace\start_span() : null;
try {
    if (null !== $span) {
        $span->name = 'app.export.chunk';
        $span->attributes['export.rowCount'] = \count($rows);
    }
    $this->writeChunk($rows);
} finally {
    if (null !== $span) {
        \DDTrace\close_span();
    }
}
```

## Audit mode

Apply the same test to existing hooks and classify each one: keep, remove, merge into the parent as a metric, or rename
later.

- Remove duplicates (interface and implementer, project and infrastructure hook), automatically covered operations, and trivial methods.
- Keep existing span names and keys: dashboards and monitors depend on them. List rename candidates instead of renaming, unless the user asks for it.
