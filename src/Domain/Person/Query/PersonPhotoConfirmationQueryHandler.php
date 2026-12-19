<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\PersonPhotoService;

final readonly class PersonPhotoConfirmationQueryHandler implements QueryHandler
{
    public function __construct(
        private PersonPhotoService $photos,
    ) {
    }

    public function handle(PersonPhotoConfirmationQuery|Query $query): array
    {
        /** @var PersonPhotoConfirmationQuery $query */
        return $this->photos->confirmation($query->person, $query->staff, $query->draft, $query->token);
    }
}
