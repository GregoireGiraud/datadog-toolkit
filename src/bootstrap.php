<?php

namespace Ggiraud\DatadogToolkit;

use Composer\InstalledVersions;

foreach ([
    'doctrine' => 'doctrine/orm',
    'auditor' => 'damienharper/auditor',
    'symfony' => 'symfony/http-kernel',
    'serializer' => 'symfony/serializer',
    'apiPlatform' => 'api-platform/state',
    'easyAdmin' => 'easycorp/easyadmin-bundle',
    'mcp' => 'mcp/sdk',
    'noise' => 'symfony/event-dispatcher',
] as $integration => $package) {
    if (Options::enabled($integration) && InstalledVersions::isInstalled($package)) {
        require_once __DIR__.'/Integration/'.$integration.'.php';
    }
}
