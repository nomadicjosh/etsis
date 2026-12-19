<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Audit bounded context: binds the ports declared under Domain\Audit. */
final class AuditServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Audit\Repository\ActorDirectory::class => \Infrastructure\Persistence\SqlActorDirectory::class,
            \Domain\Audit\Repository\AuditTrail::class => \Infrastructure\Persistence\SqlAuditTrail::class,
        ];
    }
}
