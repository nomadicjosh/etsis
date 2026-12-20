<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Repository\CampusRepository;
use Domain\ServiceFee\Service\ServiceFeeService;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Security\StudentAccess;

final readonly class OwnServiceFeesQueryHandler implements QueryHandler
{
    public function __construct(
        private ServiceFeeService $service,
        private CampusRepository $campus,
        private StudentAccess $access,
    ) {
    }

    public function handle(OwnServiceFeesQuery|Query $query): array
    {
        /** @var OwnServiceFeesQuery $query */
        $person = $this->campus->personForUser($this->access->authenticatedUserId());
        if ($query->person->value !== $person->value) {
            throw new AccessDeniedException();
        }
        return $this->service->page($person, "owner", $query->after, $query->purpose, $query->fee);
    }
}
