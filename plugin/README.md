# Datadog

**Version: 0.4.0** | Datadog Toolkit

Decide, name, and write custom Datadog APM spans in PHP projects. Prepare PHP tracer upgrades.

## Components

| Name                                                       | Type  | Description                                                                      |
| ---------------------------------------------------------- | ----- | -------------------------------------------------------------------------------- |
| [datadog-php-tracing](skills/datadog-php-tracing/SKILL.md) | Skill | Decide what to span, write ddtrace hooks in `datadog/`, and plan tracer upgrades |
| [datadog](mcp.json)                                        | MCP   | Datadog MCP server for the EU site (`app.datadoghq.eu`), OAuth login             |

The skill is opinionated: hooks stay out of application code and spans carry no metadata by default. Use the Composer package for infrastructure and helpers. Keep domain hooks in the consuming project.

The MCP server targets `mcp.datadoghq.eu` with the default `core` toolset. For
another Datadog site, change the host in [mcp.json](mcp.json); the first use
starts an OAuth login.

Skills use portable Agent Plugins 1.0 packaging for Codex, Copilot, and Claude Code.
