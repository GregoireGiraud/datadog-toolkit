<?php

namespace Ggiraud\DatadogToolkit;

use DDTrace;
use Doctrine;

datadogTraceMethod(
    Doctrine\ORM\EntityManagerInterface::class,
    'flush',
    function (): void {},
    prehook: function (DDTrace\SpanData $span): void {
        $span->name = 'doctrine.flush';
    },
);

datadogTraceMethod(
    Doctrine\ORM\EntityManager::class,
    'clear',
    function (DDTrace\SpanData $span): void {
        $span->name = 'doctrine.clear';
    },
);

datadogTraceMethod(
    Doctrine\ORM\UnitOfWork::class,
    'computeChangeSets',
    function (DDTrace\SpanData $span): void {
        $span->name = 'doctrine.uow.computeChangeSets';
    },
);

const MIN_RESULTS_FOR_SPAN = 100;

datadogTraceMethod(
    Doctrine\ORM\AbstractQuery::class,
    'execute',
    function (DDTrace\SpanData $span, array $args, mixed $result): bool {
        if (!is_countable($result) || count($result) <= MIN_RESULTS_FOR_SPAN) {
            return false;
        }

        $span->name = 'doctrine.query';
        $span->resource = $this::class.'::execute';
        $span->attributes['doctrine.resultCount'] = count($result);

        return true;
    },
);

datadogTraceMethod(
    Doctrine\ORM\Internal\Hydration\AbstractHydrator::class,
    'hydrateAll',
    function (DDTrace\SpanData $span, array $args, mixed $result): bool {
        if (!is_array($result) || count($result) <= MIN_RESULTS_FOR_SPAN) {
            return false;
        }

        $span->name = 'doctrine.hydrateAll';
        $span->resource = $this::class.'::hydrateAll';
        $span->attributes['doctrine.hydratedCount'] = count($result);

        return true;
    },
);

datadogTraceMethod(
    Doctrine\ORM\Tools\Pagination\Paginator::class,
    'getIterator',
    function (DDTrace\SpanData $span, array $args, mixed $result): bool {
        if (!is_countable($result) || count($result) <= MIN_RESULTS_FOR_SPAN) {
            return false;
        }

        $span->name = 'doctrine.paginator.iterate';
        $span->resource = $this::class.'::getIterator';
        $span->attributes['doctrine.pageSize'] = count($result);

        return true;
    },
);

// Measure scheduled entities after onFlush listeners, before SQL and UnitOfWork cleanup.
if (extension_loaded('ddtrace')) {
    \DDTrace\hook_method(
        Doctrine\ORM\UnitOfWork::class,
        'dispatchOnFlushEvent',
        null,
        static function (Doctrine\ORM\UnitOfWork $unitOfWork, string $scope, array $args, mixed $result, ?\Throwable $exception): void {
            $span = \DDTrace\active_span();
            if ($exception || 'doctrine.flush' !== $span?->name) {
                return;
            }
            $span->attributes['doctrine.scheduledInsertCount'] = count($unitOfWork->getScheduledEntityInsertions());
            $span->attributes['doctrine.scheduledUpdateCount'] = count($unitOfWork->getScheduledEntityUpdates());
            $span->attributes['doctrine.scheduledDeleteCount'] = count($unitOfWork->getScheduledEntityDeletions());
        },
    );
}
