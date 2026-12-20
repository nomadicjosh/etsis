<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\StatementCertificationService;

final readonly class StatementCertificationConfirmationQueryHandler implements QueryHandler
{
    public function __construct(
        private StatementCertificationService $certifications,
    ) {
    }

    public function handle(StatementCertificationConfirmationQuery|Query $query): array
    {
        /** @var StatementCertificationConfirmationQuery $query */
        $q = $query;
        return $this->certifications->confirmed(
            $q->id,
            $q->version,
            $q->statement,
            $q->statementVersion,
            $q->action,
            $q->reason,
            $q->attested,
            $q->operation,
            $q->token,
        );
    }
}
