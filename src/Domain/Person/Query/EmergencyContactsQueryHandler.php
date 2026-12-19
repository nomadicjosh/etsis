<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Repository\PersonAccountRepository;
use Domain\Person\Service\EmergencyContactsService;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Security\StudentAccess;

use function Codefy\Framework\Helpers\trans;

final readonly class EmergencyContactsQueryHandler implements QueryHandler
{
    public function __construct(
        private EmergencyContactsService $contacts,
        private PersonAccountRepository $people,
        private StudentAccess $access,
    ) {
    }

    public function handle(EmergencyContactsQuery|Query $query): array
    {
        /** @var EmergencyContactsQuery $query */
        if ($query->staff && $query->person !== null) {
            return ['person_id' => $query->person->value] + $this->contacts->staffView($query->person);
        }
        $own = $this->people->findByUser($this->access->authenticatedUserId())
        ?? throw new AccessDeniedException(trans('The account needs its person record.'));
        $expected = $query->person ?? $own->id;
        return ['person_id' => $expected->value] + $this->contacts->view($expected);
    }
}
