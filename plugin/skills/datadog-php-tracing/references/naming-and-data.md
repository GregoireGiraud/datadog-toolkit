# Naming and data

## Span name

```text
<root>.<domain>[.<component>].<action>
```

- Dot-separated camelCase segments.
- `root` is `app`. Framework hooks use the framework root: `doctrine`, `symfony`, `apiPlatform`.
- `domain[.component]` is the `$operationPrefix` given to the helpers: `rehearsal`, `rehearsal.cache`, `parfreetion.crawler`. Add the component only when the domain has several.
- `action` is usually the hooked method; the helpers append it.
- Named outbound business calls use the `http.<target>` prefix: `app.http.youtube.createPlaylist`.
- Names are stable and low-cardinality: no IDs, counts, or user input. A dynamic segment only comes from a small bounded set, such as a workflow name.

| Good                                    | Rejected                                                        |
| --------------------------------------- | --------------------------------------------------------------- |
| `app.rehearsal.generate`                | `Generate rehearsal` (sentence)                                 |
| `app.parfreetion.crawler.getPartitions` | `app.parfreetion.partition_crawler.get_partitions` (snake_case) |
| `app.http.youtube.createPlaylist`       | `RehearsalManager -> generate` (separator)                      |
| `doctrine.uow.computeChangeSets`        | `app.rehearsal.generate.42` (dynamic value)                     |

## Resource

- Hook on a concrete class: leave the resource unset with `setDatadogOperation()`; Datadog displays the name.
- Hook on an interface or abstract class: set the concrete `Class::method` with `setDatadogResource()`.

`traceMethod()` makes this choice at call time.

## Metadata and metrics

Default: none. Name, duration, and error status usually answer the question. Add a field only when you can state the
question it answers, such as "which liturgical function makes recommendations slow?".

- Write attributes directly to `$span->attributes`. Keep counts numeric and IDs as strings. Preserve the types used by existing queries.
- Use application-specific keys for business data. Keys such as `operation.name`, `resource.name` and `service.name` represent span properties in 2.x.
- Keys are camelCase `<entity>.<field>` and reuse the project's field names: `piece.title`, `piece.id`.
- Counts end with `Count` and sizes carry their unit: `recommendation.resultCount`, `file.sizeBytes`.
- For an entity, put its string form (`__toString()` or title) and its id in separate fields. Skip the string form when the entity is a person.
- Bound free-form strings with `boundedDatadogValue()`. Bounding limits size, not sensitivity.
- When extending an existing hook, keep its existing keys; renaming is separate work.

Typical worthwhile fields:

- input size and result size;
- main entity id and title;
- flags that change the cost: `cacheHit`, `dryRun`, `withFilter`;
- bounded enum values: type, status, transition;
- file size in bytes.

Never attach:

- secrets, tokens, credentials;
- payloads, request or response bodies;
- personal data outside `usr.*`;
- unbounded free text such as user input, lyrics, descriptions;
- values that duplicate the name, the resource, or automatic tags.

Documented exception: MCP tool arguments, bounded, on the MCP span and the root span. Debugging agent calls is their
purpose.

## Errors

Flag unexpected failures only.

- An exception propagating through a traced method flags the span automatically.
- An expected business refusal thrown as an exception (not found, validation): `unset($span->exception)` in the closure.
- A swallowed failure, or a protocol that answers success with an error payload: `setDatadogError($span, $type, $message)` sets `error.type` and `error.message`. Add `setDatadogRootError()` when the whole request failed.
- No dedicated "error" span.

## Root span

Tag the root span with `setDatadogRootContext()` only for request-level context worth filtering requests on: MCP tool
and outcome, a protocol outcome. Rewrite the root resource only when several operations share one route, as MCP does.

## User

- The user class implements `DatadogUserInterface::getDatadogMetadata()` with app-defined keys, for example `name`, `email`, `roles`, `user_type`.
- `SetDatadogUserSubscriber` calls `\DDTrace\set_user()` on `kernel.request` with `getUserIdentifier()`, the metadata, and `impersonator` during switch-user.
- Propagation stays off. When on, the tracer sends `usr.id` to downstream services in trace headers, encoded but not encrypted. Enable it only when a downstream service needs the user and the identifier is not personal data.
