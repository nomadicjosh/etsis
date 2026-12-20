<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\StatementCertificationService;

final readonly class StatementCertificationReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private StatementCertificationService $certifications,
    ) {
    }

    public function handle(StatementCertificationReviewQuery|Query $query): array
    {
        /** @var StatementCertificationReviewQuery $query */
        $q = $query;
        return $this->certifications->review(
            $q->id,
            $q->version,
            $q->statement,
            $q->statementVersion,
            $q->action,
            $q->reason,
            $q->attested,
        );
    }
}
