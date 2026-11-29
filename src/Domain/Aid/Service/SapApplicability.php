<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\AcademicCalendar\Repository\AcademicCalendarRepository;
use Domain\Aid\ValueObject\SapApplicabilityRules;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\LoadDeterminationRepository;
use Domain\Student\Service\LoadDeterminationLedger;
use Domain\Student\Service\StudentProgramStatusLedger;
use Domain\Student\StudentProgram;
use Domain\Student\ValueObject\LoadDeterminationSnapshot;

use function Codefy\Framework\Helpers\trans;

/** Internal verified category evidence. The assessment coordinator owns authorization and the student lock. */
final readonly class SapApplicability
{
    public function __construct(
        private AcademicCalendarRepository $calendar,
        private StudentProgramStatusLedger $programs,
        private LoadDeterminationLedger $loads,
        private LoadDeterminationRepository $records,
        private Clock $clock,
    ) {
    }

    public function categories(array $input): array
    {
        LedgerSchema::keys($input, ['cohort_year_id', 'load_code']);
        $year = $input['cohort_year_id'] === null ? null :
        $this->calendar->year(new EntityId($input['cohort_year_id']));
        $result = ['cohort' => $year === null ? null : ['id' => $year['id'], 'code' => $year['code']],
            'load_code' => $input['load_code']];
        SapApplicabilityRules::categories($result);
        return $result;
    }

    public function collect(
        array $schedule,
        StudentProgram $pursuit,
        array $term,
        ?EntityId $load,
        HistoryReadBudget $budget,
    ): ?array {
        $entries = array_values(array_filter($schedule['entries'], static fn(array $e): bool =>
            $term['ends_on'] >= $e['from'] && ($e['through'] === null || $term['ends_on'] <= $e['through'])));
        $cohort = array_any($entries, static fn(array $e): bool => isset($e['categories']['cohort'])) ?
        $this->programs->recordedCohort($pursuit, budget: $budget) : null;
        $needed = array_any($entries, static fn(array $e): bool => isset($e['categories']['load_code']) &&
            (!isset($e['categories']['cohort']) || $e['categories']['cohort']['id'] === $cohort['catalog']['year_id']));
        if ($needed && $load === null) {
            throw new \InvalidArgumentException(trans(
                'Choose the recorded enrollment-load determination required by this SAP schedule.'
            ));
        }
        if (!$needed && $load !== null) {
            throw new \InvalidArgumentException(trans('This SAP schedule does not use a load determination.'));
        }
        if ($cohort === null && !$needed) {
            return null;
        }
        $snapshot = ['cohort' => $cohort, 'load' => $needed ? $this->load($load, $budget) : null];
        SapApplicabilityRules::snapshot($snapshot, $this->scope($pursuit, $term), $this->clock->now()->format('Y-m-d'));
        return $snapshot;
    }

    private function scope(StudentProgram $pursuit, array $term): array
    {
        return ['student_id' => $pursuit->studentId->value, 'pursuit_id' => $pursuit->id->value,
            'program' => ['id' => $pursuit->programId->value], 'term' => $term];
    }

    private function load(EntityId $id, HistoryReadBudget $budget): array
    {
        $stored = $this->loads->restore($id, $budget) ?? throw new RecordNotFoundException();
        return ['id' => $id->value, 'event_id' => (string) $stored->event->eventId(),
            'definition' => $stored->event->payload()['snapshot']];
    }

    public function verify(array $snapshot, StudentProgram $pursuit, HistoryReadBudget $budget): void
    {
        if (
            $snapshot['cohort'] !== null && LedgerSchema::hash($snapshot['cohort']) !== LedgerSchema::hash(
                $this->programs->recordedCohort($pursuit, $snapshot['cohort']['position'], $budget)
            )
        ) {
            throw new CorruptHistoryException();
        }
        if (
            $snapshot['load'] !== null && LedgerSchema::hash($snapshot['load']) !== LedgerSchema::hash(
                $this->load(new EntityId($snapshot['load']['id']), $budget)
            )
        ) {
            throw new CorruptHistoryException();
        }
    }

    public function current(array $snapshot, StudentProgram $pursuit, HistoryReadBudget $budget): bool
    {
        $this->verify($snapshot, $pursuit, $budget);
        return $snapshot['cohort'] === null || LedgerSchema::hash($snapshot['cohort']['catalog']) ===
        LedgerSchema::hash($this->programs->recordedCohort($pursuit, budget: $budget)['catalog']);
    }

    public function choices(StudentProgram $pursuit, array $term, ?EntityId $after, HistoryReadBudget $budget): array
    {
        $rows = $this->records->page($pursuit->studentId, $pursuit->id, new EntityId($term['id']), $after);
        $items = [];
        foreach (array_slice($rows, 0, 10) as $row) {
            $source = $this->load(new EntityId($row['id']), $budget);
            $s = new LoadDeterminationSnapshot($source['definition']);
            if ($s->classification !== null) {
                SapApplicabilityRules::snapshot(
                    ['cohort' => null, 'load' => $source],
                    $this->scope($pursuit, $term),
                    $this->clock->now()->format('Y-m-d')
                );
                $items[] = ['id' => $row['id'], 'as_of_date' => $s->data['as_of_date'],
                    'credits_milli' => $s->creditsMilli, 'classification' => $s->classification];
            }
        }
        return ['items' => $items, 'next_after' => count($rows) > 10 ? $rows[9]['id'] : null];
    }
}
