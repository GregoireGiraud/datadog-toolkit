<?php

namespace Ggiraud\DatadogToolkit;

use Composer\InstalledVersions;
use DDTrace;
use Symfony;

if (InstalledVersions::isInstalled('symfony/form')) {
    datadogTraceMethod(
        Symfony\Component\Form\FormInterface::class,
        'handleRequest',
        function (DDTrace\SpanData $span): void {
            $span->name = 'symfony.forms.handleRequest';
            $span->resource = $this->getConfig()->getType()->getInnerType()::class;
        },
    );
}

if (InstalledVersions::isInstalled('symfony/validator')) {
    datadogTraceMethod(
        Symfony\Component\Validator\Validator\ValidatorInterface::class,
        'validate',
        function (DDTrace\SpanData $span): void {
            $span->name = 'symfony.validator.validate';
            $span->resource = $this::class.'::validate';
        },
    );

    datadogTraceMethod(
        Symfony\Component\Validator\ConstraintValidator::class,
        'validate',
        function (DDTrace\SpanData $span): void {
            $span->name = 'symfony.constraint.validate';
            $span->resource = $this::class.'::validate';
        },
    );
}

if (InstalledVersions::isInstalled('symfony/security-core')) {
    datadogTraceMethod(
        Symfony\Component\Security\Core\Authorization\Voter\Voter::class,
        'voteOnAttribute',
        function (DDTrace\SpanData $span): void {
            $span->name = 'symfony.voter.voter';
            $span->resource = $this::class.'::voteOnAttribute';
        },
        prehook: function (): ?bool {
            return Options::enabled('noise') && $this instanceof \EasyCorp\Bundle\EasyAdminBundle\Security\SecurityVoter ? false : null;
        },
    );
}

if (InstalledVersions::isInstalled('symfony/security-http')) {
    datadogTraceMethod(
        Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface::class,
        'getUserBadgeFrom',
        function (DDTrace\SpanData $span): void {
            $span->name = 'symfony.security.accessToken.getUserBadgeFrom';
            $span->resource = $this::class.'::getUserBadgeFrom';
        },
    );
}
