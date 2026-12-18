<?php

declare(strict_types=1);

namespace Ggiraud\DatadogToolkit\Tests;

use Ggiraud\DatadogToolkit\DatadogMetadataInterface;
use Ggiraud\DatadogToolkit\McpArguments;
use PHPUnit\Framework\TestCase;

use function Ggiraud\DatadogToolkit\datadogEntityMetadata;
use function Ggiraud\DatadogToolkit\datadogTracedMethods;

final class ToolkitTest extends TestCase
{
    public function testRegisteredMethodsExist(): void
    {
        $methods = datadogTracedMethods();
        self::assertNotEmpty($methods);
        foreach ($methods as [$class, $method]) {
            self::assertTrue(method_exists($class, $method), $class.'::'.$method);
        }
    }

    public function testExplicitMetadataCannotReplaceIdentity(): void
    {
        $entity = new class implements DatadogMetadataInterface {
            public function getId(): int
            {
                return 42;
            }

            public function getDatadogMetadata(): array
            {
                return ['id' => 999, 'class' => 'Wrong', 'label' => 'Explicit', 'flag' => false];
            }
        };
        $metadata = datadogEntityMetadata($entity);
        self::assertSame('42', $metadata['entity.id']);
        self::assertNotSame('Wrong', $metadata['entity.class']);
        self::assertSame('Explicit', $metadata['entity.label']);
        self::assertSame('false', $metadata['entity.flag']);
    }

    public function testStringConversionIsOptInAndLazyObjectsAreUntouched(): void
    {
        $entity = new class implements \Stringable, DatadogMetadataInterface {
            public bool $rendered = false;

            public function getId(): int
            {
                return 1;
            }

            public function __toString(): string
            {
                $this->rendered = true;

                return 'secret';
            }

            public function getDatadogMetadata(): array
            {
                throw new \LogicException();
            }
        };
        self::assertSame('1', datadogEntityMetadata($entity)['entity.id']);
        self::assertFalse($entity->rendered);
        $reflection = new \ReflectionClass($entity);
        $ghost = $reflection->newLazyGhost(static fn () => throw new \LogicException());
        self::assertSame([], datadogEntityMetadata($ghost));
        self::assertTrue($reflection->isUninitializedLazyObject($ghost));
    }

    public function testRedactionPrecedesBoundingAndExclusionsWin(): void
    {
        $data = ['items' => [(object) ['access_token' => 'secret', 'X-Api-Key' => 'key', 'email' => 'private']], 'id' => 1];
        self::assertNull(McpArguments::capture('get', $data, []));
        $options = ['capture_arguments' => ['get'], 'redact' => ['email']];
        self::assertNull(McpArguments::capture('write', $data, $options));
        self::assertNull(McpArguments::capture('get', $data, $options + ['exclude' => ['get']]));
        self::assertSame('{"items":[{"access_token":"[REDACTED]","X-Api-Key":"[REDACTED]","email":"[REDACTED]"}],"id":1}', McpArguments::capture('get', $data, $options));
        self::assertSame('{"password":"[REDAC…', McpArguments::capture('get', ['password' => 'secret'], $options + ['max_length' => 20]));
        self::assertSame('[unserializable]', McpArguments::capture('get', [NAN], $options));
    }
}
