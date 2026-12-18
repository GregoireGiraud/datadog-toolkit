<?php

declare(strict_types=1);

namespace Ggiraud\DatadogToolkit;

use Composer\InstalledVersions;
use Symfony\Component\Config\Resource\FileExistenceResource;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class DatadogToolkitBundle extends AbstractBundle
{
    public function loadExtension(array $config, ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        $path = Options::path();
        $container->addResource(is_file($path) ? new FileResource($path) : new FileExistenceResource($path));
        if (Options::enabled('noise')) {
            $configurator->services()->set(HttpNoiseSubscriber::class)->autoconfigure();
        }
        if (!InstalledVersions::isInstalled('symfony/security-bundle')) {
            return;
        }

        $services = $configurator->services();
        if (Options::enabled('user')) {
            $services->set(SetDatadogUserSubscriber::class)->autowire()->autoconfigure();
        }
        if (Options::enabled('impersonation')) {
            $services->set(ImpersonationLogger::class)->autowire()->autoconfigure()->tag('monolog.logger', ['channel' => 'impersonation']);
        }
    }
}
