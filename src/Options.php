<?php

declare(strict_types=1);

namespace Ggiraud\DatadogToolkit;

use Composer\InstalledVersions;

final class Options
{
    public static function path(): string
    {
        return InstalledVersions::getRootPackage()['install_path'].'/config/datadog.php';
    }

    /** @return array<string, mixed> */
    public static function all(): array
    {
        static $options = null;
        if (null === $options) {
            $file = self::path();
            $options = is_file($file) ? require $file : [];
        }

        return $options;
    }

    public static function enabled(?string $integration = null): bool
    {
        $options = self::all();

        return ($options['enabled'] ?? true) && (null === $integration || ($options['integrations'][$integration] ?? true));
    }
}
