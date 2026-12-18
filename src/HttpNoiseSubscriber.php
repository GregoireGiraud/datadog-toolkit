<?php

declare(strict_types=1);

namespace Ggiraud\DatadogToolkit;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final readonly class HttpNoiseSubscriber implements EventSubscriberInterface
{
    /** @return array<string, array{string, int}> */
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::TERMINATE => ['onTerminate', -1024]];
    }

    public function onTerminate(TerminateEvent $event): void
    {
        if (!$event->getResponse()->isSuccessful() || !\function_exists('DDTrace\root_span')) {
            return;
        }
        $root = \DDTrace\root_span();
        $request = $event->getRequest();
        if (null === $root || $root->exception || isset($root->attributes['error.type']) || !in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return;
        }

        $noise = Options::all()['noise'] ?? [];
        $routes = $noise['routes'] ?? ['_wdt', '_profiler', '_profiler_search', '_profiler_home', '_profiler_open_file', '_profiler_router', '_profiler_exception', '_profiler_phpinfo', '_profiler_search_results', '_profiler_panel', '_profiler_asset', '_asset_mapper'];
        $paths = $noise['paths'] ?? ['/health', '/healthz', '/favicon.ico', '/robots.txt'];
        if ($event->getResponse()->headers->has('X-Assets-Dev') || in_array($request->attributes->get('_route'), $routes, true) || in_array($request->getPathInfo(), $paths, true)) {
            \DDTrace\set_priority_sampling(\DD_TRACE_PRIORITY_SAMPLING_USER_REJECT);
        }
    }
}
