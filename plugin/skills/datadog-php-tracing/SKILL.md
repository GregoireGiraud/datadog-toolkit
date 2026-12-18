---
name: datadog-php-tracing
description: "Add, audit, or prune custom Datadog APM spans in PHP and Symfony projects that use ddtrace hooks in a datadog/ directory. Use when: deciding whether an operation deserves a span, tracing a feature, naming spans or tags, choosing span metadata or metrics, attaching the user or root-span context, reviewing existing hooks for noise and duplicates, or upgrading the PHP tracer."
argument-hint: "Feature, hook file, or target ddtrace version"
---

# Datadog PHP Tracing

The toolkit targets ddtrace 2.x. For a project running 1.x, use the [ddtrace 1.x examples and bootstrap instructions](references/ddtrace-1.md).

Decide which operations deserve a custom span, then write the hook in the project's `datadog/`
directory. **No span** is a valid outcome, and often the right one.

Personal conventions this skill enforces:

- Hooks live in `datadog/`, loaded through Composer `autoload.files`. Application services stay free of tracing code.
- Every span hook goes through `traceMethod()` or `datadogTraceMethod()` for consistent naming and resource assignment.
- A span carries no metadata until a field answers a concrete investigation question.

For tracer upgrades, follow [Upgrading ddtrace](references/upgrading.md). Use the procedure below for changes to instrumentation.

## Procedure

### 1. Map the existing tracing

- Read `datadog/instrumentation.php`, the toolkit options in `config/datadog.php`, the domain hooks, and any `datadog/AGENTS.md`.
- List what already appears around the target: automatic spans (Symfony kernel, controllers, events, Messenger, Twig, PDO, curl, Guzzle, CLI) and existing project hooks.
- When `datadog/` or the helpers are missing, follow [Bootstrap](references/hooks.md#bootstrap).

Done when you can name every existing span on the target's path.

### 2. Decide per candidate

Apply [what to span](references/what-to-span.md) to each candidate operation, and to each existing hook when auditing.
Write a decision table: candidate, decision (span, child span, no span, remove), reason.

Done when every candidate has a decision with a one-line reason.

### 3. Name and enrich

Apply [naming and data](references/naming-and-data.md) to each retained span: name, resource, then metadata, errors, and
root or user context only where justified.

### 4. Write the hooks

Follow [hooks and helpers](references/hooks.md). One file per business feature under `datadog/domain/`, required from
`datadog/domain.php`. Check the toolkit before considering another infrastructure hook.

### 5. Verify

- Exercise the traced path once with `DD_TRACE_DEBUG=1`. Tracing closures are sandboxed, so their errors stay silent otherwise.
- When a Datadog trace is reachable, check name, resource, meta, metrics, and error flag on one real trace; use the `datadog` MCP span search when its tools are available. Otherwise state that the APM display is unverified.

Done when every check above is reported as done or not done.

## Report

Return the decision table, the changed files, and the verification status, including what remains unverified.
