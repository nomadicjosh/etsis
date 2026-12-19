<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\PersonPhotoService;

final readonly class PersonPhotoReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private PersonPhotoService $photos,
    ) {
    }

    public function handle(PersonPhotoReceiptQuery|Query $query): ?array
    {
        /** @var PersonPhotoReceiptQuery $query */
        return $this->photos->receipt($query->person, $query->staff, $query->draft, $query->token);
    }
}
