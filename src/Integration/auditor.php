<?php

namespace Ggiraud\DatadogToolkit;

use DDTrace;
use DH;

datadogTraceMethod(
    DH\Auditor\Transaction\TransactionProcessorInterface::class,
    'process',
    function (DDTrace\SpanData $span): void {
        $span->name = 'doctrine.auditor.process';
        $span->resource = $this::class.'::process';
    },
);
