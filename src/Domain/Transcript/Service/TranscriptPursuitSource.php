<?php

declare(strict_types=1);

namespace Domain\Transcript\Service;

use Domain\AcademicRecord\Service\WorkPursuitLedger;
use Domain\DegreeAudit\ValueObject\AcademicInputSet;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;
use Domain\Student\Service\StudentProgramStatusLedger;

use function Codefy\Framework\Helpers\trans;

/** Internal ownership reads. Callers authorize; preparation holds the student lock. */
final readonly class TranscriptPursuitSource
{
    public function __construct(
        private WorkPursuitLedger $work,
        private StudentRecordRepository $students,
        private StudentProgramStatusLedger $statuses,
    ) {
    }

    public function context(EntityId $student, EntityId $assignment, HistoryReadBudget $budget): array
    {
        $record = $this->students->assignment($assignment);
        if ($record->studentId->value !== $student->value) {
            throw new RecordNotFoundException(trans('Program pursuit not found.'));
        }
        return $this->statuses->documentContext($record, $budget);
    }

    /** Curated current choices; original document labels are verified separately during snapshot capture. */
    public function choices(EntityId $student, HistoryReadBudget $budget): array
    {
        $items = [];
        $after = null;
        do {
            $rows = $this->students->assignments($student, $after, 21);
            foreach (array_slice($rows, 0, 20) as $row) {
                if (count($items) >= 100) {
                    throw new HistoryReadLimitException('Use the institutional bulk transcript process.');
                }
                $after = new EntityId($row['id']);
                $context = $this->context($student, $after, $budget);
                $program = $this->students->program(new EntityId($context['program_id']));
                $term = $this->students->term(new EntityId($context['entry_term_id']));
                $items[] = ['id' => $after->value, 'code' => $program['code'], 'title' => $program['title'],
                    'entry_term_code' => $term['code'], 'status' => $context['status']];
            }
        } while (count($rows) > 20);
        return $items;
    }

    /** Original attributed work only. Reuse approvals for degree audits never duplicate transcript ownership. */
    public function filter(
        AcademicInputSet $inputs,
        EntityId $student,
        array $assignments,
        HistoryReadBudget $budget,
    ): AcademicInputSet {
        $included = [];
        $references = [];
        $owners = [];
        foreach ($inputs->references as $reference) {
            $root = $this->work->load(new EntityId($reference['credit_id']), $budget);
            $scope = $root->projection();
            if ($scope === null) {
                if ($reference['removed']) {
                    continue;
                }
                throw new ValidationException([['field' => 'academic_history', 'message' => trans(
                    'Academic work needs recorded pursuit attribution before a pursuit-specific transcript '
                    . 'can be prepared. Ask the records office to review the original work; no partial copy was made.'
                )]]);
            }
            $source = ['student_id' => $student->value, 'credit_id' => $reference['credit_id'],
                'origin' => $reference['origin'], 'source_id' => $reference['source_id']];
            if (WorkPursuitLedger::fingerprint($source) !== WorkPursuitLedger::fingerprint($scope['source'])) {
                throw new CorruptHistoryException();
            }
            $owner = $scope['owner_assignment_id'];
            if (!isset($owners[$owner])) {
                try {
                    $owners[$owner] = $this->context($student, new EntityId($owner), $budget);
                } catch (RecordNotFoundException) {
                    throw new CorruptHistoryException();
                }
            }
            // Include omitted ownership in the private digest, so a corrected attribution requires a new review.
            $references[] = $reference + ['owner_assignment_id' => $owner, 'pursuit_version' => $root->playhead()];
            if (in_array($owner, $assignments, true) && !$reference['removed']) {
                $included[$reference['credit_id']] = true;
            }
        }
        return new AcademicInputSet($inputs->status, array_values(array_filter(
            $inputs->items,
            static fn(array $row): bool => isset($included[$row['id']])
        )), $references);
    }
}
