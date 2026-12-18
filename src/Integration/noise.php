<?php

namespace Ggiraud\DatadogToolkit;

use DDTrace;
use DH;
use Mcp;
use Symfony;

if (!extension_loaded('ddtrace')) {
    return;
}

// Register after the integration so returning false drops its shared dispatch span before listeners run.
// Dropping on close cannot remove a span with retained children; dropping in an observer desynchronizes legacy hooks.
\DDTrace\install_hook(
    DDTrace\Integrations\Symfony\SymfonyIntegration::class.'::loadSymfony',
    null,
    static function (): void {
        datadogTraceMethod(
            Symfony\Component\EventDispatcher\EventDispatcher::class,
            'dispatch',
            function (): void {},
            recurse: true,
            prehook: function (DDTrace\SpanData $span, array $args): ?bool {
                $event = $args[0] ?? null;
                if (!\is_object($event)) {
                    return null;
                }

                $eventName = \is_string($args[1] ?? null) ? $args[1] : $event::class;
                $shouldDrop = $event instanceof Symfony\Component\Form\FormEvent
                    || $event instanceof DH\Auditor\Event\LifecycleEvent
                    || $event instanceof Mcp\Event\ToolListChangedEvent
                    || $event instanceof Mcp\Event\ResourceTemplateListChangedEvent
                    || 'debug.security.authorization.vote' === $eventName
                    || 'EasyCorp\\Bundle\\EasyAdminBundle\\Event\\AfterEntityBuiltEvent' === $eventName
                    || str_starts_with($eventName, 'Symfony\\UX\\TwigComponent\\Event\\');

                return $shouldDrop ? false : null;
            },
        );
    },
);
