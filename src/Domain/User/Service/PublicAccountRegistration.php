<?php

declare(strict_types=1);

namespace Domain\User\Service;

use Domain\Person\Repository\PersonAccountRepository;
use Domain\Person\Service\PersonRegistrationService;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Exception\PublicRegistrationRefusedException;
use PDOException;
use Throwable;

/** Prospect signup never adopts a matching person or grants staff/student capabilities. */
final readonly class PublicAccountRegistration
{
    public function __construct(
        private PersonRegistrationService $people,
        private PersonAccountRepository $accounts,
        private PublicRegistrationPolicyProvider $policy,
        private UnitOfWork $transactions,
    ) {
    }

    public function register(
        string $given,
        string $family,
        #[\SensitiveParameter] string $email,
        string $username,
        #[\SensitiveParameter] string $passwordHash,
        string $middle = '',
    ): void {
        $email = strtolower(trim($email));
        $username = trim($username);
        try {
            $this->transactions->run(function () use (
                $given,
                $family,
                $email,
                $username,
                $passwordHash,
                $middle
            ): void {
                $this->assertPolicy($email);
                if ($this->accounts->emailInUse($email) || $this->accounts->usernameInUse($username)) {
                    // Same public outcome as creation, without changing credentials, links or existing facts.
                    return;
                }
                $this->people->register(
                    EntityId::generate(),
                    $given,
                    $family,
                    $email,
                    $username,
                    $passwordHash,
                    middleName: $middle
                );
                $this->assertPolicy($email);
            });
        } catch (PDOException $error) {
            // A genuine uniqueness race is neutral only after the failed transaction has rolled back.
            if (
                !in_array((string) $error->getCode(), ['23000', '23505'], true)
                || (!$this->accounts->emailInUse($email) && !$this->accounts->usernameInUse($username))
            ) {
                throw $error;
            }
            $this->assertPolicy($email);
        }
    }

    private function assertPolicy(#[\SensitiveParameter] string $email): void
    {
        try {
            $policy = $this->policy->current();
        } catch (Throwable) {
            throw new PublicRegistrationRefusedException('unavailable');
        }
        if (!$policy->enabled) {
            throw new PublicRegistrationRefusedException('closed');
        }
        if (!$policy->permits($email)) {
            throw new PublicRegistrationRefusedException('domain');
        }
    }
}
