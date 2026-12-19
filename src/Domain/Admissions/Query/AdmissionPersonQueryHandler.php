<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionsService;

final readonly class AdmissionPersonQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionsService $admissions)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionPersonQuery|Query $query): array
    {
        /** @var AdmissionPersonQuery $query */
        $person = $this->admissions->person($query->person);
        return [
            "id" => $person->id->value,
            "given_name" => $person->givenName,
            "family_name" => $person->familyName,
            "institutional_id" => $person->institutionalId->value,
            "identity_version" => $person->identityVersion,
        ];
    }
}
