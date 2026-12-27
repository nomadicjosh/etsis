<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\PersonProfileAccess;
use Domain\Student\Service\StudentDirectoryPrivacy;

final readonly class ProfileReviewPrivacyQueryHandler implements QueryHandler
{
    public function __construct(
        private StudentDirectoryPrivacy $privacy,
        private PersonProfileAccess $authorization,
    ) {
    }

    public function handle(ProfileReviewPrivacyQuery|Query $query): array
    {
        /** @var ProfileReviewPrivacyQuery $query */
        return $this->privacy->profileReview($query->person, $this->authorization);
    }
}
