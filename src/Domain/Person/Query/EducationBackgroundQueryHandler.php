<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Repository\PersonAccountRepository;
use Domain\Person\Service\EducationBackgroundService;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Security\StudentAccess;

use function Codefy\Framework\Helpers\trans;

final readonly class EducationBackgroundQueryHandler implements QueryHandler
{
    public function __construct(
        private EducationBackgroundService $education,
        private PersonAccountRepository $people,
        private StudentAccess $access,
    ) {
    }

    public function handle(EducationBackgroundQuery|Query $query): array
    {
        /** @var EducationBackgroundQuery $query */
        if ($query->staff && $query->person !== null) {
            return ['person_id' => $query->person->value] + $this->education->staffView($query->person);
        }
        $own = $this->people->findByUser($this->access->authenticatedUserId())
        ?? throw new AccessDeniedException(trans('The account needs its person record.'));
        $expected = $query->person ?? $own->id;
        return ['person_id' => $expected->value] + $this->education->view($expected);
    }
}
