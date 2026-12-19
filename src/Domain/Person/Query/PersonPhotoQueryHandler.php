<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\PersonPhotoService;

final readonly class PersonPhotoQueryHandler implements QueryHandler
{
    public function __construct(
        private PersonPhotoService $photos,
    ) {
    }

    public function handle(PersonPhotoQuery|Query $query): array
    {
        /** @var PersonPhotoQuery $query */
        return $this->photos->view($query->person, $query->staff);
    }
}
