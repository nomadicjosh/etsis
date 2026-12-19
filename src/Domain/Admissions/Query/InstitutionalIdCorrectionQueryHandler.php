<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionsService;

final readonly class InstitutionalIdCorrectionQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionsService $admissions)
    {
    }

    /** @return array{id: string, institutional_id: string, identity_version: int} */
    public function handle(InstitutionalIdCorrectionQuery|Query $query): array
    {
        /** @var InstitutionalIdCorrectionQuery $query */
        $person = $this->admissions->institutionalIdCorrection(
            $query->person,
            $query->institutionalId,
            $query->identityVersion,
            $query->reason,
        );
        return [
            "id" => $person->id->value,
            "institutional_id" => $person->institutionalId->value,
            "identity_version" => $person->identityVersion,
        ];
    }
}
