<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Access\Repository\AccessRepository;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\ValueObject\EntityId;

/** Who may read or change the institution's Pell participation. */
final readonly class PellParticipationAuthority
{
    public const string PERMISSION = 'admin:pell:configure';

    public function __construct(private AccessRepository $permissions, private StudentAccess $access)
    {
    }

    /** Checks the signed-in session and the stored grants, so a stale session cannot act. */
    public function actor(): EntityId
    {
        $actor = $this->access->requirePermission(self::PERMISSION);
        if (
            $this->access->authenticatedUserId()->value !== $actor->value
            || !$this->permissions->allows($actor->value, self::PERMISSION)
            || !$this->permissions->allows($actor->value, 'admin:dashboard')
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }
}
