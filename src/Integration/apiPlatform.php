<?php

namespace Ggiraud\DatadogToolkit;

use ApiPlatform;
use DDTrace;

const PROCESSOR_SPAN = 'apiPlatform.processor.process';

const PROVIDER_SPAN = 'apiPlatform.provider.provide';

datadogTraceMethod(
    ApiPlatform\State\ProviderInterface::class,
    'provide',
    function (DDTrace\SpanData $span, array $args, mixed $retval, ?\Throwable $exception): void {
        $span->resource = $this::class.'::provide';

        $operation = $args[0] ?? null;
        if (!$exception && !hasStateParent($span) && isDatadogItemOperation($operation)
            && !$operation instanceof ApiPlatform\Metadata\Post
            && is_object($retval) && isDatadogOperationEntity($operation, $retval)) {
            setDatadogEntityRootContext($retval);
        }
    },
    recurse: true,
    prehook: function (DDTrace\SpanData $span): void {
        $span->name = PROVIDER_SPAN;
    },
);

datadogTraceMethod(
    ApiPlatform\State\ProcessorInterface::class,
    'process',
    function (DDTrace\SpanData $span, array $args, mixed $retval, ?\Throwable $exception): void {
        $span->resource = $this::class.'::process';

        $operation = $args[1] ?? null;
        if ($exception || hasStateParent($span) || !isDatadogItemOperation($operation) || $operation instanceof ApiPlatform\Metadata\McpTool) {
            return;
        }

        // The outer HTTP processor often returns a Response after persisting its input.
        $entity = is_object($retval) && isDatadogOperationEntity($operation, $retval) ? $retval : ($args[0] ?? null);
        if (is_object($entity) && isDatadogOperationEntity($operation, $entity)) {
            setDatadogEntityRootContext($entity);
        }
    },
    recurse: true,
    prehook: function (DDTrace\SpanData $span): void {
        $span->name = PROCESSOR_SPAN;
    },
);

datadogTraceMethod(
    ApiPlatform\State\Pagination\PaginatorInterface::class,
    'getTotalItems',
    function (DDTrace\SpanData $span, array $args, mixed $total): bool {
        static $seen = new \WeakMap();
        if (isset($seen[$this])) {
            return false;
        }
        $seen[$this] = true;

        $span->name = 'apiPlatform.paginator.getTotalItems';
        $span->resource = $this::class.'::getTotalItems';
        $span->attributes['apiPlatform.totalItems'] = (int) $total;

        return true;
    },
);

// Only the outer operation owns the response. A nested provider can load a related item.
function hasStateParent(DDTrace\SpanData $span): bool
{
    for ($parent = $span->parent; null !== $parent; $parent = $parent->parent) {
        if (in_array($parent->name, [PROVIDER_SPAN, PROCESSOR_SPAN], true)) {
            return true;
        }
    }

    return false;
}

function isDatadogItemOperation(mixed $operation): bool
{
    if ($operation instanceof ApiPlatform\Metadata\McpTool) {
        return !$operation instanceof ApiPlatform\Metadata\McpToolCollection
            && str_starts_with((string) $operation->getName(), 'get_');
    }

    return $operation instanceof ApiPlatform\Metadata\HttpOperation
        && !$operation instanceof ApiPlatform\Metadata\CollectionOperationInterface;
}

function isDatadogOperationEntity(ApiPlatform\Metadata\Operation $operation, object $entity): bool
{
    $class = $operation->getClass();

    return null !== $class && $entity instanceof $class;
}
