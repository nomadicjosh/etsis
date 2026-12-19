<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\PersonPhotoService;

final readonly class PersonPhotoDraftQueryHandler implements QueryHandler
{
    public function __construct(
        private PersonPhotoService $photos,
    ) {
    }

    public function handle(PersonPhotoDraftQuery|Query $query): array
    {
        /** @var PersonPhotoDraftQuery $query */
        return $this->photos->draft($query->person, $query->staff, $query->draft);
    }
}
