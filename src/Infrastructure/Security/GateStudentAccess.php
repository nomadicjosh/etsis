<?php

declare(strict_types=1);

namespace Infrastructure\Security;

use Codefy\Framework\Auth\Gate;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\AuthenticationRequiredException;
use Domain\Shared\Security\DutyAvailability;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\ValueObject\EntityId;
use Qubus\Exception\Data\TypeException;
use ReflectionException;

final readonly class GateStudentAccess implements StudentAccess
{
    /** @param DutyAvailability|null $duties institution-level switches, such as optional Pell; null keeps every duty */
    public function __construct(private Gate $gate, private ?DutyAvailability $duties = null)
    {
    }

    /**
     * @throws ReflectionException
     */
    public function authenticatedUserId(): EntityId
    {
        return $this->actor();
    }

    /**
     * @throws ReflectionException
     * @throws TypeException
     */
    public function requirePermission(string $permission): EntityId
    {
        $actor = $this->actor();
        if ($this->disabled($permission) || !$this->gate->can($permission)) {
            throw new AccessDeniedException('Access denied.');
        }

        return $actor;
    }

    /**
     * @throws ReflectionException
     * @throws TypeException
     */
    public function requireOwnerOrPermission(?EntityId $ownerUserId, string $permission): EntityId
    {
        $actor = $this->actor();
        if (
            $this->disabled($permission) ||
            ($ownerUserId?->value !== $actor->value && !$this->gate->can($permission))
        ) {
            throw new AccessDeniedException('Access denied.');
        }

        return $actor;
    }

    /** A switched-off workflow stays closed to staff and owners alike. */
    private function disabled(string $permission): bool
    {
        return $this->duties !== null && !$this->duties->available($permission);
    }

    /**
     * @throws ReflectionException
     */
    private function actor(): EntityId
    {
        $user = $this->gate->current();
        if (!is_object($user) || !isset($user->user_id) || !is_string($user->user_id)) {
            throw new AuthenticationRequiredException('Authentication required.');
        }

        return new EntityId($user->user_id);
    }
}
