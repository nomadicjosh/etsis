<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\PersonRegistrationService;

final readonly class StaffCreatedPersonQueryHandler implements QueryHandler
{
    public function __construct(private PersonRegistrationService $registration)
    {
    }

    /** @return array{id: string, institutional_id: string, identity_version: int} */
    public function handle(StaffCreatedPersonQuery|Query $query): array
    {
        /** @var StaffCreatedPersonQuery $query */
        $person = $this->registration->staffReceipt(
            $query->operation,
            $query->givenName,
            $query->familyName,
            $query->email,
            $query->institutionalId,
        );
        return [
            "id" => $person->id->value,
            "institutional_id" => $person->institutionalId->value,
            "identity_version" => $person->identityVersion,
        ];
    }
}
