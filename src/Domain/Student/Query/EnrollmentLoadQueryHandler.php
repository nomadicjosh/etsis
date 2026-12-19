<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\EnrollmentLoadService;

final readonly class EnrollmentLoadQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentLoadService $loads)
    {
    }

    /** @return array<string, mixed> */
    public function handle(EnrollmentLoadQuery|Query $query): array
    {
        /** @var EnrollmentLoadQuery $query */
        $m = $query;
        return $this->loads->review($m->student, $m->pursuit, $m->term, $m->channel);
    }
}
