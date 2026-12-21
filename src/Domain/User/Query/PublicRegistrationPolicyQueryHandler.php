<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\User\Service\PublicRegistrationPolicyProvider;
use Domain\User\ValueObject\PublicRegistrationPolicy;

final readonly class PublicRegistrationPolicyQueryHandler implements QueryHandler
{
    public function __construct(
        private PublicRegistrationPolicyProvider $registration,
    ) {
    }

    public function handle(PublicRegistrationPolicyQuery|Query $query): PublicRegistrationPolicy
    {
        /** @var PublicRegistrationPolicyQuery $query */
        return $this->registration->current();
    }
}
