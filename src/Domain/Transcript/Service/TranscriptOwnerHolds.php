<?php

declare(strict_types=1);

namespace Domain\Transcript\Service;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\Repository\TranscriptReleasePolicyRepository;

/**
 * Whether a student's open official transcript requests are on hold, said the way the student may see it. Internal
 * port: the caller has already verified the signed-in owner or staff duty.
 */
final readonly class TranscriptOwnerHolds
{
    public function __construct(
        private TranscriptReleaseHolds $holds,
        private TranscriptReleasePolicyRepository $policies,
        private AdmissionsRepository $admissions,
    ) {
    }

    /** @return list<array{rule:string,office:?string}> */
    public function forStudent(EntityId $student, ?HistoryReadBudget $budget = null): array
    {
        $rules = $this->policies->current()->holdRules;
        if (!$rules->configured()) {
            return [];
        }
        return TranscriptReleaseHolds::forOwner($this->holds->evaluate(
            $student,
            $this->admissions->student($student)->personId,
            $rules,
            $budget,
        ));
    }

    /**
     * Adds `on_hold` to each request; only pending and prepared requests can be on hold.
     *
     * @param list<array<string,mixed>> $requests Rows with `student_id` and `status`.
     * @return list<array<string,mixed>>
     */
    public function annotate(array $requests): array
    {
        $byStudent = [];
        $budget = new HistoryReadBudget();
        foreach ($requests as &$request) {
            $open = in_array($request['status'] ?? null, ['pending', 'ready'], true);
            $student = (string) $request['student_id'];
            if ($open && !array_key_exists($student, $byStudent)) {
                $byStudent[$student] = $this->forStudent(new EntityId($student), $budget);
            }
            $request['on_hold'] = $open ? $byStudent[$student] : [];
        }
        unset($request);
        return $requests;
    }
}
