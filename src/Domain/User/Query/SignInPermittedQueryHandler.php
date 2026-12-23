<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\User\Service\LoginSessionAuthority;

final readonly class SignInPermittedQueryHandler implements QueryHandler
{
    public function __construct(
        private LoginSessionAuthority $sessions,
    ) {
    }

    public function handle(SignInPermittedQuery|Query $query): bool
    {
        /** @var SignInPermittedQuery $query */
        return $this->sessions->permits($query->cookie);
    }
}
