<?php

declare(strict_types=1);

namespace Ggiraud\DatadogToolkit\Tests;

use Ggiraud\DatadogToolkit\ImpersonationLogger;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Event\LogoutEvent;
use Symfony\Component\Security\Http\Event\SwitchUserEvent;
use Symfony\Component\Security\Http\Event\TokenDeauthenticatedEvent;

final class ImpersonationLoggerTest extends TestCase
{
    public function testAllExitPathsRecordOnlyTheTwoIdentifiers(): void
    {
        $admin = new Account(1);
        $target = new Account(2);
        $token = new SwitchUserToken($target, 'main', [], new UsernamePasswordToken($admin, 'main'));
        $storage = new TokenStorage();
        $storage->setToken($token);
        $container = new Container();
        $container->set('security.token_storage', $storage);
        $logger = $this->createMock(LoggerInterface::class);
        $messages = [];
        $logger->expects(self::exactly(4))->method('notice')->willReturnCallback(static function (string $message, array $context) use (&$messages): void {
            self::assertSame(['admin_id' => 1, 'target_id' => 2], $context);
            $messages[] = $message;
        });
        $subscriber = new ImpersonationLogger(new Security($container), $logger);
        $request = new Request();
        $subscriber->onIdentityChange(new SwitchUserEvent($request, $target, $token));
        $subscriber->onIdentityChange(new SwitchUserEvent($request, $admin, $token->getOriginalToken()));
        $subscriber->onIdentityChange(new LogoutEvent($request, $token));
        $subscriber->onDeauthentication(new TokenDeauthenticatedEvent($token, $request));
        self::assertSame(['Impersonation started', 'Impersonation ended', 'Impersonation ended', 'Impersonation ended'], $messages);
    }
}

final readonly class Account implements UserInterface
{
    public function __construct(private int $id)
    {
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getUserIdentifier(): string
    {
        return 'private@example.test';
    }

    public function getRoles(): array
    {
        return [];
    }
}
