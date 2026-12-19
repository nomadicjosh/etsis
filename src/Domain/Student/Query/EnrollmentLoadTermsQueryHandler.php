<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\EnrollmentLoadService;
use Domain\Student\Service\LoadDeterminationService;

final readonly class EnrollmentLoadTermsQueryHandler implements QueryHandler
{
    public function __construct(
        private EnrollmentLoadService $loads,
        private LoadDeterminationService $determinations,
    ) {
    }

    /** @return array<string, mixed> */
    public function handle(EnrollmentLoadTermsQuery|Query $query): array
    {
        /** @var EnrollmentLoadTermsQuery $query */
        $m = $query;
        if ($m->forRecords) {
            return $this->determinations->terms($m->student, $m->pursuit, $m->channel, $m->search, $m->after);
        }
        return $this->loads->terms($m->student, $m->pursuit, $m->channel, $m->search, $m->after);
    }
}
