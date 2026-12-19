<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\EnrollmentLoadPolicyService;

final readonly class EnrollmentLoadPolicyReceiptQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentLoadPolicyService $policies)
    {
    }

    /** @return array<string, mixed> */
    public function handle(EnrollmentLoadPolicyReceiptQuery|Query $query): array
    {
        /** @var EnrollmentLoadPolicyReceiptQuery $query */
        $m = $query;
        return $this->policies->publicationReceipt($m->program, $m->operation);
    }
}
