<?php

namespace Ggiraud\DatadogToolkit;

use DDTrace\SpanData;
use Symfony\Component\Serializer\Serializer;

foreach (['serialize', 'deserialize', 'normalize', 'denormalize'] as $method) {
    // Recursion stays off so a collection does not generate a span per object.
    datadogTraceMethod(
        Serializer::class,
        $method,
        function (SpanData $span) use ($method): void {
            $span->name = 'symfony.serializer.'.$method;
        },
    );
}
