<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\StatementCertificationService;

final readonly class StatementCertificationQueryHandler implements QueryHandler
{
    public function __construct(
        private StatementCertificationService $certifications,
    ) {
    }

    public function handle(StatementCertificationQuery|Query $query): array
    {
        /** @var StatementCertificationQuery $query */
        return $this->certifications->show($query->id, $query->offset, $query->revision);
    }
}
