<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\AcademicDetailsService;
use Domain\AcademicRecord\ValueObject\AcademicDateDecisionScope;
use Domain\AcademicRecord\ValueObject\AcademicDateKind;

final readonly class CommittedAcademicDatesQueryHandler implements QueryHandler
{
    public function __construct(private AcademicDetailsService $dates)
    {
    }

    /** @return array<string, mixed> */
    public function handle(CommittedAcademicDatesQuery|Query $query): array
    {
        /** @var CommittedAcademicDatesQuery $query */
        $q = $query;
        return match ($q->scope) {
            AcademicDateDecisionScope::Chronology => $this->dates->committedChronology(
                $q->student,
                $q->section,
                $q->token,
            ),
            AcademicDateDecisionScope::Details => $this->dates->committedDetails(
                $q->student,
                $q->section,
                $q->token,
            ),
            AcademicDateDecisionScope::Completion => $this->dates->committed(
                $q->student,
                $q->section,
                $q->token,
            ),
            AcademicDateDecisionScope::Period => $this->dates->committed(
                $q->student,
                $q->section,
                $q->token,
                kind: AcademicDateKind::Period,
            ),
        };
    }
}
