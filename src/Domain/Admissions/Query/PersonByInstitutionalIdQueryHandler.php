<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionsService;

final readonly class PersonByInstitutionalIdQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionsService $admissions)
    {
    }

    /** @return array<string,mixed> */
    public function handle(PersonByInstitutionalIdQuery|Query $query): array
    {
        /** @var PersonByInstitutionalIdQuery $query */
        $person = $this->admissions->personByInstitutionalId($query->institutionalId);
        return [
            "id" => $person->id->value,
            "institutional_id" => $person->institutionalId->value,
            "given_name" => $person->givenName,
            "family_name" => $person->familyName,
            "identity_version" => $person->identityVersion,
        ];
    }
}
