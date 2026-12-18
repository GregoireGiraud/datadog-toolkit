<?php

namespace Ggiraud\DatadogToolkit;

use DDTrace;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Controller\CrudControllerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Filter\FilterInterface;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FilterDataDto;

function traceEasyAdminCrudMethod(string $method): void
{
    datadogTraceMethod(
        CrudControllerInterface::class,
        $method,
        function (DDTrace\SpanData $span, array $args, mixed $retval, ?\Throwable $exception) use ($method): void {
            $span->name = 'easyAdmin.controller.'.$method;
            $span->resource = $this::class.'::'.$method;

            if ('persistEntity' === $method && !$exception && is_object($args[1] ?? null)) {
                setDatadogEntityRootContext($args[1]);
            }
        },
        recurse: true,
        prehook: in_array($method, ['detail', 'edit', 'delete'], true) ? function (DDTrace\SpanData $span, array $args): void {
            $context = $args[0] ?? null;
            if ($context instanceof AdminContext) {
                $entity = $context->getEntity()->getInstance();
                if (null !== $entity) {
                    setDatadogEntityRootContext($entity);
                }
            }
        } : null,
    );
}

traceEasyAdminCrudMethod('index');
traceEasyAdminCrudMethod('detail');
traceEasyAdminCrudMethod('edit');
traceEasyAdminCrudMethod('new');
traceEasyAdminCrudMethod('delete');
traceEasyAdminCrudMethod('autocomplete');
traceEasyAdminCrudMethod('createEntity');
traceEasyAdminCrudMethod('updateEntity');
traceEasyAdminCrudMethod('persistEntity');
traceEasyAdminCrudMethod('deleteEntity');
traceEasyAdminCrudMethod('createEditForm');
traceEasyAdminCrudMethod('createNewForm');

datadogTraceMethod(
    FilterInterface::class,
    'apply',
    function (DDTrace\SpanData $span, array $args): void {
        $span->name = 'easyAdmin.filter.apply';
        $span->resource = $this::class.'::apply';

        $filterData = $args[1] ?? null;
        if (!$filterData instanceof FilterDataDto) {
            return;
        }

        $span->attributes['filter.property'] = $filterData->getProperty();
        $span->attributes['filter.comparison'] = $filterData->getComparison();
    },
    recurse: true,
);
