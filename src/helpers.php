<?php

namespace Ggiraud\DatadogToolkit;

use DDTrace;

/** @return list<array{string, string}> */
function datadogTracedMethods(?string $class = null, ?string $method = null): array
{
    static $methods = [];
    if (null !== $class && null !== $method) {
        $methods[] = [$class, $method];
    }

    return $methods;
}

/**
 * ddtrace binds the called object when tracing instance methods.
 *
 * @template T of object
 *
 * @param class-string<T> $class
 *
 * @param-closure-this T $posthook
 * @param-closure-this T $prehook
 */
function datadogTraceMethod(string $class, string $method, \Closure $posthook, bool $recurse = false, bool $whenLimited = false, ?\Closure $prehook = null): void
{
    datadogTracedMethods($class, $method);
    if (!Options::enabled() || !extension_loaded('ddtrace')) {
        return;
    }

    $hook = [
        'posthook' => $posthook,
        'recurse' => $recurse,
        'instrument_when_limited' => $whenLimited ? 1 : 0,
    ];
    if (null !== $prehook) {
        $hook['prehook'] = $prehook;
    }

    \DDTrace\trace_method($class, $method, $hook);
}

/**
 * @param class-string                                                                            $class
 * @param (\Closure(DDTrace\SpanData, array<int, mixed>, mixed, ?\Throwable, ?object): void)|null $enrich
 */
function traceMethod(string $class, string $method, string $operationPrefix, ?\Closure $enrich = null, bool $recurse = false, bool $whenLimited = false): void
{
    datadogTraceMethod(
        $class,
        $method,
        function (DDTrace\SpanData $span, array $args, mixed $retval, ?\Throwable $exception) use ($class, $method, $operationPrefix, $enrich): void {
            // @phpstan-ignore nullCoalesce.variable (ddtrace binds $this only for instance calls.)
            $instance = $this ?? null;

            nameDatadogMethod($span, $class, $method, $operationPrefix, $instance);
            if (null !== $enrich) {
                $enrich($span, $args, $retval, $exception, $instance);
            }
        },
        $recurse,
        $whenLimited,
    );
}

/** @internal Resolve the concrete resource at call time without loading the target at bootstrap. */
function nameDatadogMethod(DDTrace\SpanData $span, string $class, string $method, string $prefix, ?object $instance): void
{
    if (null !== $instance && $instance::class !== $class) {
        setDatadogResource($span, $instance::class, $prefix, $method);
    } else {
        setDatadogOperation($span, $prefix, $method);
    }
}

function setDatadogOperation(DDTrace\SpanData $span, string $operationPrefix, string $method): void
{
    $span->name = sprintf('app.%s.%s', $operationPrefix, $method);
}

function setDatadogResource(DDTrace\SpanData $span, string $class, string $operationPrefix, string $method): void
{
    setDatadogOperation($span, $operationPrefix, $method);
    $span->resource = $class.'::'.$method;
}

function shortClassName(string $class): string
{
    $parts = explode('\\', $class);

    return end($parts) ?: $class;
}

function setDatadogError(DDTrace\SpanData $span, string $type, string $message): void
{
    $span->attributes['error.type'] = $type;
    $span->attributes['error.message'] = $message;
}

/** @param array<string, string> $metadata */
function setDatadogRootContext(array $metadata): void
{
    $rootSpan = \function_exists('DDTrace\root_span') ? \DDTrace\root_span() : null;
    if (null === $rootSpan) {
        return;
    }

    foreach ($metadata as $key => $value) {
        $rootSpan->attributes[$key] = $value;
    }
}

function setDatadogRootError(string $type, string $message): void
{
    setDatadogRootContext([
        'error.type' => $type,
        'error.message' => $message,
    ]);
}

function boundedDatadogValue(string $value, int $maxLength = 4096): string
{
    return mb_strimwidth($value, 0, $maxLength, '…');
}

/** @return array<string, string> */
function datadogEntityMetadata(object $entity): array
{
    if ($entity instanceof DatadogUserInterface || $entity instanceof \Symfony\Component\Security\Core\User\UserInterface
        || !method_exists($entity, 'getId') || (new \ReflectionClass($entity))->isUninitializedLazyObject($entity)) {
        return [];
    }

    $class = $entity::class;
    if ($entity instanceof \Doctrine\Persistence\Proxy) {
        if (!$entity->__isInitialized()) {
            return [];
        }
        $class = get_parent_class($entity) ?: $class;
    }
    $options = Options::all()['entities'] ?? [];
    $policy = $options['classes'][$class] ?? [];
    if (!($policy['enabled'] ?? true)) {
        return [];
    }

    try {
        $id = (string) $entity->getId();
    } catch (\Throwable) {
        return [];
    }
    if ('' === $id) {
        return [];
    }

    $metadata = ['entity.id' => $id, 'entity.class' => shortClassName($class)];
    if ($entity instanceof DatadogMetadataInterface) {
        try {
            foreach ($entity->getDatadogMetadata() as $key => $value) {
                if (!is_scalar($value) || isset($metadata['entity.'.$key])) {
                    continue;
                }
                $metadata['entity.'.$key] = boundedDatadogValue(is_bool($value) ? ($value ? 'true' : 'false') : (string) $value, 200);
            }
        } catch (\Throwable) {
            // Optional enrichment must never break the operation.
        }
    }

    if (!isset($metadata['entity.label']) && ($policy['label'] ?? $options['labels'] ?? false) && $entity instanceof \Stringable) {
        try {
            $metadata['entity.label'] = boundedDatadogValue((string) $entity, 200);
        } catch (\Throwable) {
            // Preserve the identifier if rendering a label fails.
        }
    }

    return $metadata;
}

/** @param array<string, mixed> $rootMetadata
 * @return array<string, string>
 */
function datadogEntityRootMetadata(array $rootMetadata, object $entity): array
{
    return isset($rootMetadata['entity.class']) ? [] : datadogEntityMetadata($entity);
}

function setDatadogEntityRootContext(object $entity, bool $override = false): void
{
    $root = \function_exists('DDTrace\root_span') ? \DDTrace\root_span() : null;
    if (null === $root) {
        return;
    }

    $metadata = datadogEntityRootMetadata($override ? [] : $root->attributes, $entity);
    if ($override && $metadata) {
        foreach (array_keys($root->attributes) as $key) {
            if (str_starts_with($key, 'entity.')) {
                unset($root->attributes[$key]);
            }
        }
    }
    setDatadogRootContext($metadata);
}
