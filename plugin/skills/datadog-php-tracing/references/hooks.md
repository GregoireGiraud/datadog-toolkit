# Hooks and helpers

## Bootstrap

Check the root Composer manifest for `ggiraud/datadog-toolkit`. During incubation use the
local workflow in the package README only where the package is available. Preserve existing
standalone helpers elsewhere. Never install an unpublished dependency from a public registry.

In a toolkit consumer, load domain hooks through Composer `autoload.files`. Import helpers
with `use function Ggiraud\DatadogToolkit\traceMethod;` and other functions as needed.
Use `config/datadog.php` for integration options. Do not copy generic hook files into the app.

## Helpers

| Helper                                                                              | Use                                                                                                      |
| ----------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------- |
| `traceMethod($class, $method, $operationPrefix, ?$enrich, $recurse, $whenLimited)`  | Default. Name `app.<prefix>.<method>`; concrete `Class::method` resource when the instance is a subtype. |
| `datadogTraceMethod($class, $method, $posthook, $recurse, $whenLimited, ?$prehook)` | Custom names (framework roots) or full control.                                                          |
| `setDatadogOperation($span, $prefix, $method)`                                      | Name only.                                                                                               |
| `setDatadogResource($span, $class, $prefix, $method)`                               | Name and `Class::method` resource.                                                                       |
| `setDatadogError($span, $type, $message)`                                           | Flag a swallowed failure.                                                                                |
| `setDatadogRootContext($meta)`, `setDatadogRootError($type, $message)`              | Request-level context on the root span.                                                                  |
| `boundedDatadogValue($value, $maxLength)`                                           | Cap a string before attaching it.                                                                        |

Span hooks go through `traceMethod()` or `datadogTraceMethod()` for consistent naming and resource assignment. An existing
`traceManagerMethod()` is `traceMethod()` without enrichment; replace it when touching the file.

## Examples

```php
use function Ggiraud\DatadogToolkit\traceMethod;

// Interface hook: resource becomes the concrete implementation.
traceMethod(App\Media\Generator\MediaGeneratorInterface::class, 'create', 'mediaGenerator');

// High-level entry point kept visible when a request exceeds the span limit.
traceMethod(App\Rehearsal\RehearsalManager::class, 'generate', 'rehearsal', whenLimited: true);

traceMethod(
    App\Media\ImportManager::class,
    'plan',
    'mediaImport',
    static function (DDTrace\SpanData $span, array $args): void {
        $span->attributes['mediaImport.source'] = $args[0]->source->value;
        $span->attributes['mediaImport.itemCount'] = count($args[0]->items);
    },
);

// Expected refusal: keep the span, drop the error flag.
traceMethod(
    App\Catalog\PieceFinder::class,
    'findBySlug',
    'catalog',
    static function (DDTrace\SpanData $span, array $args, mixed $retval, ?Throwable $exception): void {
        if ($exception instanceof App\Catalog\PieceNotFound) {
            unset($span->exception);
        }
    },
);

```

## Mechanics

- Tracing closures run after the call and are sandboxed: errors inside them are swallowed. `DD_TRACE_DEBUG=1` reveals them.
- In a non-static posthook, `$this` is the traced instance. `traceMethod()` passes it to `$enrich` as a fifth argument, so enrichment closures can stay `static`.
- A hook on an interface or parent method traces every implementation.
- Static methods have no instance; the hook falls back to the name only.
- `#[\DDTrace\Trace]` attributes exist but put tracing into application code; this convention does not use them.
- `\DDTrace\hook_method()` and `\DDTrace\install_hook()` change spans without creating one. `src/Integration/noise.php` drops noisy event-dispatch spans; `src/Integration/mcp.php` re-applies the root resource at the end of the request.

## Recursion and span limit

Both options default to off; turn one on only for the case below.

- **`recurse`**: without it, a call to a hooked method nested inside another call of the same hooked method produces no span. Enable it only when implementations of one hooked method call each other and each level matters. The API Platform provider and processor chain is the reference case: a provider delegating to another provider shows as nested spans.
- **`whenLimited`** (`instrument_when_limited`): once a trace reaches `DD_TRACE_SPANS_LIMIT` (1000 by default), the tracer stops creating spans, typically after an N+1 burst of SQL spans. Hooks marked `whenLimited` keep producing spans, so the macro flow stays readable while the detailed spans disappear. Reserve it for a handful of high-level entry points: on a method called dozens of times per request it would feed the flood it is meant to survive.

## Infrastructure spans

The toolkit provides these spans among others. Domain files do not hook the same methods again.

| Span                                            | Hook                                            | Resource                 |
| ----------------------------------------------- | ----------------------------------------------- | ------------------------ |
| `doctrine.flush`                                | `EntityManagerInterface::flush`                 | —                        |
| `doctrine.clear`                                | `EntityManager::clear`                          | —                        |
| `doctrine.uow.computeChangeSets`                | `UnitOfWork::computeChangeSets`                 | —                        |
| `symfony.validator.validate`                    | `ValidatorInterface::validate`                  | concrete `Class::method` |
| `symfony.constraint.validate`                   | `ConstraintValidator::validate`                 | concrete `Class::method` |
| `symfony.voter.voter`                           | `Voter::voteOnAttribute`                        | concrete `Class::method` |
| `symfony.security.accessToken.getUserBadgeFrom` | `AccessTokenHandlerInterface::getUserBadgeFrom` | concrete `Class::method` |
| `apiPlatform.provider.provide`                  | `ProviderInterface::provide`, recursive         | concrete `Class::method` |
| `apiPlatform.processor.process`                 | `ProcessorInterface::process`, recursive        | concrete `Class::method` |
| `app.mcp.handle`                                | MCP SDK `RequestHandlerInterface::handle`              | —                        |

## MCP over API Platform

All MCP calls share one HTTP route, so the default trace cannot tell tools apart. `src/Integration/mcp.php`:

- records request type and id, tool name, bounded tool arguments only when explicitly enabled, and resource URI on the MCP span and the root span;
- renames the root resource `mcp_tool_<name>` or `mcp_<request type>`, and re-applies it after `HttpKernel::handle`, because the Symfony integration renames the root span by route afterwards;
- sets `mcp.outcome` and flags errors for thrown exceptions, JSON-RPC error responses, and tool results marked `isError`, which travel as successful HTTP responses.
