<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Access\Repository\AccessRepository;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\ValueObject\EntityId;

/** Shared current session and SQL duties for restricted source and verification decisions. */
final readonly class IsirAuthority
{
    public const string VERIFY = 'sis:isir:verify';
    public const string REPORT = 'sis:isir:report';
    public const string RESOLVE = 'sis:isir:resolve';

    public function __construct(private StudentAccess $access, private AccessRepository $roles)
    {
    }
    public function forAccess(StudentAccess $access): self
    {
        return new self($access, $this->roles);
    }
    public function lock(): void
    {
        $this->roles->lock();
    }
    public function actor(?string $duty = null, ?EntityId $expected = null): EntityId
    {
        $actor = $this->access->authenticatedUserId();
        foreach (
            array_unique([IsirService::READ, 'sis:student:read',
            ...($duty === null ? [] : [$duty])]) as $permission
        ) {
            if (
                $this->access->requirePermission($permission)->value !== $actor->value ||
                !$this->roles->allows($actor->value, $permission)
            ) {
                throw new AccessDeniedException();
            }
        }
        if ($expected !== null && $actor->value !== $expected->value) {
            throw new AccessDeniedException();
        }
        return $actor;
    }
}
