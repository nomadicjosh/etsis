<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\User\Service\InstitutionalLoginAttempts;
use Domain\User\ValueObject\InstitutionalAuthorizationReceipt;

final readonly class InstitutionalAuthorizationQueryHandler implements QueryHandler
{
    public function __construct(
        private InstitutionalLoginAttempts $attempts,
    ) {
    }

    public function handle(InstitutionalAuthorizationQuery|Query $query): InstitutionalAuthorizationReceipt
    {
        /** @var InstitutionalAuthorizationQuery $query */
        $started = $this->attempts->started($query->provider, $query->browser->value);
        return new InstitutionalAuthorizationReceipt(
            $started->provider,
            $query->browser->seal($started->authorizationUrl),
            $started->expiresAt,
            $started->stateHash
        );
    }
}
