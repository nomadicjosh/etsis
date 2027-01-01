<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\EnrollmentVerificationService;

final readonly class EnrollmentVerificationSettingsQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentVerificationService $verifications)
    {
    }

    /** @return array{enabled: bool, note: ?string} */
    public function handle(EnrollmentVerificationSettingsQuery|Query $query): array
    {
        return $this->verifications->settings();
    }
}
