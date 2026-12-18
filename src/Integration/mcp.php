<?php

namespace Ggiraud\DatadogToolkit;

use DDTrace;
use Mcp;
use Symfony;

// Every MCP call shares one HTTP route; this file makes tools distinguishable in APM.

function setDatadogMcpRootResource(): void
{
    $rootSpan = \function_exists('DDTrace\root_span') ? \DDTrace\root_span() : null;
    if (null === $rootSpan) {
        return;
    }

    $toolName = $rootSpan->attributes['mcp.tool.name'] ?? null;
    if (\is_string($toolName)) {
        $safeToolName = preg_replace('/[^A-Za-z0-9_.-]+/', '_', $toolName) ?: 'unknown';
        $rootSpan->resource = 'mcp_tool_'.boundedDatadogValue($safeToolName, 100);

        return;
    }

    $requestType = $rootSpan->attributes['mcp.request.type'] ?? null;
    if (\is_string($requestType)) {
        $rootSpan->resource = 'mcp_'.str_replace('/', '_', $requestType);
    }
}

/** @param array<string, string> $context */
function setDatadogMcpError(DDTrace\SpanData $span, string $type, string $message, array $context = []): void
{
    $context['mcp.outcome'] = 'error';
    foreach ($context as $key => $value) {
        $span->attributes[$key] = $value;
    }
    setDatadogRootContext($context);
    setDatadogError($span, $type, $message);
    setDatadogRootError($type, $message);
}

datadogTraceMethod(
    Mcp\Server\Handler\Request\RequestHandlerInterface::class,
    'handle',
    function (DDTrace\SpanData $span, array $args, mixed $retval, ?\Throwable $exception): void {
        setDatadogOperation($span, 'mcp', 'handle');

        $request = $args[0] ?? null;
        if (!$request instanceof Mcp\Schema\JsonRpc\Request) {
            return;
        }

        $context = [
            'mcp.request.type' => $request::getMethod(),
            'mcp.request.id' => (string) $request->getId(),
        ];

        if ($request instanceof Mcp\Schema\Request\CallToolRequest) {
            $arguments = McpArguments::capture($request->name, $request->arguments, Options::all()['mcp'] ?? []);
            $context['mcp.tool.name'] = $request->name;
            if (null !== $arguments) {
                $context['mcp.tool.arguments'] = $arguments;
            }
        } elseif ($request instanceof Mcp\Schema\Request\ReadResourceRequest) {
            $context['mcp.resource.uri'] = boundedDatadogValue($request->uri);
        }

        foreach ($context as $key => $value) {
            $span->attributes[$key] = $value;
        }

        setDatadogRootContext($context);
        setDatadogMcpRootResource();

        if (null !== $exception) {
            $errorCode = $exception instanceof \InvalidArgumentException ? '-32602' : '-32603';
            setDatadogMcpError($span, $exception::class, $exception->getMessage(), ['mcp.error.code' => $errorCode]);

            return;
        }

        // JSON-RPC errors and tool errors travel as successful HTTP responses.
        if ($retval instanceof Mcp\Schema\JsonRpc\Error) {
            setDatadogMcpError($span, Mcp\Schema\JsonRpc\Error::class, $retval->message, [
                'mcp.error.code' => (string) $retval->code,
                'mcp.error.message' => boundedDatadogValue($retval->message),
            ]);

            return;
        }

        if ($retval instanceof Mcp\Schema\JsonRpc\Response && $retval->result instanceof Mcp\Schema\Result\CallToolResult && $retval->result->isError) {
            $errorContext = [];
            $structuredContent = $retval->result->structuredContent;
            if (is_array($structuredContent)) {
                foreach (['code' => 'mcp.error.code', 'field' => 'mcp.error.field', 'row' => 'mcp.error.row'] as $key => $attribute) {
                    $value = $structuredContent[$key] ?? null;
                    if (is_string($value) || is_int($value)) {
                        $errorContext[$attribute] = (string) $value;
                    }
                }
            }

            setDatadogMcpError($span, 'MCP tool error', 'The tool returned an error result.', $errorContext);

            return;
        }

        $span->attributes['mcp.outcome'] = 'success';
        setDatadogRootContext(['mcp.outcome' => 'success']);
    },
);

if (extension_loaded('ddtrace')) {
    // The Symfony integration renames the root span by route after the handler returns.
    \DDTrace\hook_method(
        Symfony\Component\HttpKernel\HttpKernel::class,
        'handle',
        null,
        static function (): void {
            setDatadogMcpRootResource();
        },
    );
}
