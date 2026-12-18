<?php

declare(strict_types=1);

namespace Ggiraud\DatadogToolkit;

use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Http\Event\LogoutEvent;
use Symfony\Component\Security\Http\Event\SwitchUserEvent;
use Symfony\Component\Security\Http\Event\TokenDeauthenticatedEvent;
use Symfony\Component\Security\Http\SecurityEvents;

final readonly class ImpersonationLogger
{
    public function __construct(private Security $security, private LoggerInterface $impersonationLogger)
    {
    }

    #[AsEventListener]
    public function onDeauthentication(TokenDeauthenticatedEvent $event): void
    {
        $token = $event->getOriginalToken();
        if ($token instanceof SwitchUserToken) {
            $this->log($token, false);
        }
    }

    #[AsEventListener(event: SecurityEvents::SWITCH_USER)]
    #[AsEventListener(event: LogoutEvent::class)]
    public function onIdentityChange(SwitchUserEvent|LogoutEvent $event): void
    {
        $entering = $event instanceof SwitchUserEvent && $event->getToken() instanceof SwitchUserToken;
        $token = ($entering || $event instanceof LogoutEvent) ? $event->getToken() : $this->security->getToken();
        if ($token instanceof SwitchUserToken) {
            $this->log($token, $entering);
        }
    }

    private function log(SwitchUserToken $token, bool $entering): void
    {
        $admin = $token->getOriginalToken()->getUser();
        $target = $token->getUser();
        if (is_callable([$admin, 'getId']) && is_callable([$target, 'getId'])) {
            $this->impersonationLogger->notice($entering ? 'Impersonation started' : 'Impersonation ended', [
                'admin_id' => $admin->getId(),
                'target_id' => $target->getId(),
            ]);
        }
    }
}
