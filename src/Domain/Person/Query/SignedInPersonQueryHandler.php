<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Repository\PersonAccountRepository;
use Domain\Shared\Security\StudentAccess;

final readonly class SignedInPersonQueryHandler implements QueryHandler
{
    public function __construct(private PersonAccountRepository $people, private StudentAccess $access)
    {
    }

    /** The linked person's identifier, or null when the account has no person record. */
    public function handle(SignedInPersonQuery|Query $query): ?string
    {
        return $this->people->findByUser($this->access->authenticatedUserId())?->id->value;
    }
}
