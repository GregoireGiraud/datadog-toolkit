# Upgrading ddtrace

1. Record the installed Composer package, the loaded extension version in each runtime (web, CLI, workers and CI), and the Agent version. Read the release notes and migration guide for the exact target. Capture a representative trace for each runtime that sends traces.
2. Update the package lock and the native installation together. Check installer flags and artifacts for the PHP ABI, thread safety and operating system in use. Rebuild affected images and verify the extension and effective settings in each runtime.
3. Inventory hook APIs, extension settings and trace serialization in tests. Review saved queries, monitors and dashboards that filter by a changed field or depend on its type.
4. Compare traces with debug logging and PHP deprecations enabled. Check service, resource, attributes, error status, and SQL or HTTP spans under filtered events. Verify delivery to the Agent and in APM. Report runtime, transport and APM checks separately. Record the previous image or package versions and configuration for rollback.

## From 1.x to 2.x

- Follow the [Datadog 2.0 migration guide](https://github.com/DataDog/dd-trace-php/blob/2.0.0/UPGRADE-2.0.md). The release installer uses `--php-bin` and no longer takes `--enable-tracing`. Check that the old standalone AppSec and profiling extensions are absent from loaded INI files. Compare effective profiling and AppSec settings with the baseline.
- The sidecar negotiates V1 with Agent 7.79 or newer and falls back to v0.4 with older Agents. Confirm the chosen transport and decide whether to adopt client-side stats, now enabled by default. Compare trace metrics when changing where they are computed.
- Migrate project-owned reads and writes to `SpanData::$attributes`. Preserve string IDs, types used by existing queries and numeric measurements. Rename custom uses of reserved keys such as `operation.name` and record the corresponding query changes. The namespaced `DDTrace\trace_method()` remains supported.
- Tests using `dd_trace_serialize_closed_spans()` must read `chunks[*].spans` and the chunk trace ID. Span attributes are under `attributes` and `error` is a boolean when present. Verify synthetic errors as well as propagated exceptions.
