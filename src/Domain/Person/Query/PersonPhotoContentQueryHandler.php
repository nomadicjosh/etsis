<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\PersonPhotoService;

final readonly class PersonPhotoContentQueryHandler implements QueryHandler
{
    public function __construct(
        private PersonPhotoService $photos,
    ) {
    }

    public function handle(PersonPhotoContentQuery|Query $query): string
    {
        /** @var PersonPhotoContentQuery $query */
        return $this->photos->content($query->person, $query->staff, $query->draft);
    }
}
