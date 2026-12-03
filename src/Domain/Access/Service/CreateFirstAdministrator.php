<?php

declare(strict_types=1);

namespace Domain\Access\Service;

use Codefy\Framework\Support\Password;
use Domain\Access\Repository\AccessRepository;
use Domain\Person\Service\PersonRegistrationService;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use DomainException;
use InvalidArgumentException;

/** Deployment console only; never expose first-administrator creation through an HTTP route. */
final readonly class CreateFirstAdministrator
{
    public function __construct(
        private AccessRepository $access,
        private PersonRegistrationService $people,
        private BootstrapAccess $bootstrap,
        private UnitOfWork $transactions,
        private int $minimumPasswordLength = 26,
    ) {
        if ($minimumPasswordLength < 1 || $minimumPasswordLength > 4096) {
            throw new InvalidArgumentException('Configure a password minimum from 1 through 4096 characters.');
        }
    }

    public function create(
        string $given,
        string $family,
        string $email,
        #[\SensitiveParameter] string $password,
    ): EntityId {
        if (
            mb_strlen($password) < $this->minimumPasswordLength || strlen($password) > 4096
            || str_contains($password, "\0") || !mb_check_encoding($password, 'UTF-8')
            || trim($given) === '' || trim($family) === ''
        ) {
            throw new InvalidArgumentException('Use complete names and the configured password length.');
        }
        return $this->transactions->run(function () use ($given, $family, $email, $password): EntityId {
            $this->access->lock();
            if ($this->access->anySuper()) {
                throw new DomainException('A super administrator already exists. Use access administration.');
            }
            $operation = EntityId::generate();
            $username = 'p_' . strtr(substr(hash('sha256', $operation->value), 0, 18), '0123456789', 'abcdefghij');
            $person = $this->people->register(
                $operation,
                $given,
                $family,
                $email,
                $username,
                Password::hash($password),
            );
            $user = $person->ownerUserId ?? throw new DomainException('The new person has no linked account.');
            $this->bootstrap->assignFirstAdministrator($user);
            if (!$this->access->isSuper($user->value)) {
                throw new ConcurrentModificationException('The initial administrator assignment changed.');
            }
            return $user;
        });
    }
}
