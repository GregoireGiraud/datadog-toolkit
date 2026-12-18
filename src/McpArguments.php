<?php

declare(strict_types=1);

namespace Ggiraud\DatadogToolkit;

final class McpArguments
{
    /** @param array{capture_arguments?: bool|list<string>, exclude?: list<string>, redact?: list<string>, max_length?: positive-int} $options */
    public static function capture(string $tool, mixed $arguments, array $options): ?string
    {
        $capture = $options['capture_arguments'] ?? false;
        if (!(true === $capture || (is_array($capture) && in_array($tool, $capture, true))) || in_array($tool, $options['exclude'] ?? [], true)) {
            return null;
        }

        $sensitive = ['password', 'passwd', 'secret', 'token', 'authorization', 'cookie', 'apikey', 'credential', ...($options['redact'] ?? [])];
        try {
            $json = json_encode($arguments, JSON_THROW_ON_ERROR, 64);
            $data = json_decode($json, false, 64, JSON_THROW_ON_ERROR);
            self::mask($data, array_map(self::normalize(...), $sensitive));

            return boundedDatadogValue(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $options['max_length'] ?? 4096);
        } catch (\Throwable) {
            return '[unserializable]';
        }
    }

    private static function normalize(string $key): string
    {
        return strtolower((string) preg_replace('/[^a-zA-Z0-9]/', '', $key));
    }

    /** @param list<string> $sensitive */
    private static function mask(mixed &$value, array $sensitive): void
    {
        if (!is_object($value) && !is_array($value)) {
            return;
        }
        foreach ($value as $key => &$child) {
            $field = self::normalize((string) $key);
            if (array_any($sensitive, static fn (string $name): bool => str_contains($field, $name))) {
                $child = '[REDACTED]';
            } else {
                self::mask($child, $sensitive);
            }
        }
    }
}
