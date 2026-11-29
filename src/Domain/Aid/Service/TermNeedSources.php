<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\ValueObject\IsirCoordinationSnapshot;
use Domain\Aid\ValueObject\TermNeed;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;
use Domain\Student\Service\StudentProgramStatusLedger;

use function Codefy\Framework\Helpers\trans;

/** Internal protected source reader. The budget coordinator authorizes, locks and curates its responses. */
final readonly class TermNeedSources
{
    public function __construct(
        private IsirLedger $isir,
        private IsirCoordination $coordination,
        private StudentRecordRepository $students,
        private StudentProgramStatusLedger $programs,
        private Clock $clock,
    ) {
    }

    private function source(EntityId $id, array $scope, int $year, HistoryReadBudget $budget): array
    {
        $r = $this->isir->load($id, $budget, lock: false) ?? throw new RecordNotFoundException();
        $s = $r['state'];
        $latest = $s['transactions'][$s['latest']];
        if (($s['person']['person_id'] ?? null) !== $scope['person_id'] || $latest['year'] !== $year) {
            throw new AccessDeniedException();
        }
        $collection = $this->coordination->collect(new EntityId($scope['person_id']), $id, $budget);
        $summary = $this->coordination->summary($s, $collection);
        if (
            $s['disposition'] !== 'reviewed' || !$summary['intake_ready'] || $latest['sai'] === null ||
            $s['person']['identity_version'] !== $scope['identity'][0] ||
            $s['person']['institutional_id'] !== $scope['identity'][1] ||
            $s['person']['given_name'] !== $scope['identity'][2] ||
            $s['person']['family_name'] !== $scope['identity'][3] ||
            $latest['processed_on'] > $this->clock->now()->format('Y-m-d') ||
            $collection['review_not_before'] > $this->clock->now()->format('Y-m-d')
        ) {
            throw new \InvalidArgumentException(trans('Complete the current ISIR intake and person review first.'));
        }
        $last = $r['history'][count($r['history']) - 1];
        return ['id' => $id->value, 'version' => $r['version'], 'event_id' => $last['event_id'],
            'year' => $latest['year'], 'number' => $latest['number'], 'sai' => $latest['sai'],
            'person_id' => $scope['person_id'], 'coordination' => $collection['snapshot']];
    }

    public function collect(array $input, array $scope, array $definition): array
    {
        LedgerSchema::keys($input, ['pursuit_id', 'source_id', 'funding_program', 'assistance',
            'coa_reference', 'assistance_reference', 'qualified']);
        $budget = IsirCoordination::budget();
        $a = $this->students->assignment(new EntityId($input['pursuit_id']));
        if ($a->studentId->value !== $scope['student_id']) {
            throw new AccessDeniedException();
        }
        $this->programs->verify($a, $budget);
        $source = $this->source(new EntityId($input['source_id']), $scope, $definition['year'], $budget);
        $n = array_diff_key($input, ['source_id' => true]) + [
            'program' => $this->students->program($a->programId), 'source' => $source,
            'reviewed_on' => $this->clock->now()->format('Y-m-d'),
            'result' => TermNeed::calculate($definition['costs'], $source['sai'], $input['assistance'])];
        TermNeed::validate($n, $definition);
        return $n;
    }

    public function verify(array $n, array $definition, HistoryReadBudget $budget): void
    {
        $a = $this->students->assignment(new EntityId($n['pursuit_id']));
        $this->programs->verify($a, $budget);
        if ($a->studentId->value !== $definition['student_id'] || $a->programId->value !== $n['program']['id']) {
            throw new CorruptHistoryException();
        }
        $s = $n['source'];
        $r = $this->isir->load(new EntityId($s['id']), $budget, lock: false) ?? throw new CorruptHistoryException();
        $state = $this->isir->stateBefore($r['history'], $s['version']);
        $source = $state['transactions'][$state['latest']] ?? throw new CorruptHistoryException();
        if (
            ($r['history'][$s['version'] - 1]['event_id'] ?? null) !== $s['event_id'] ||
            ($state['person']['person_id'] ?? null) !== $s['person_id'] || $state['disposition'] !== 'reviewed' ||
            $source['year'] !== $s['year'] || $source['number'] !== $s['number'] || $source['sai'] !== $s['sai']
        ) {
            throw new CorruptHistoryException();
        }
        if ($source['processed_on'] > $n['reviewed_on']) {
            throw new CorruptHistoryException();
        }
        foreach ($s['coordination']['sources'] as $ref) {
            $related = $this->isir->load(new EntityId($ref['id']), $budget, lock: false)
            ?? throw new CorruptHistoryException();
            if (
                ($related['history'][$ref['version'] - 1]['event_id'] ?? null) !== $ref['event_id'] ||
                IsirCoordinationSnapshot::basis($this->isir->stateBefore($related['history'], $ref['version'])) !==
                $ref['source_hash']
            ) {
                throw new CorruptHistoryException();
            }
        }
    }

    public function current(array $n, array $scope, array $definition, ?HistoryReadBudget $budget = null): bool
    {
        try {
            return LedgerSchema::hash($n['source']) === LedgerSchema::hash($this->source(
                new EntityId($n['source']['id']),
                $scope,
                $definition['year'],
                $budget ?? IsirCoordination::budget()
            ));
        } catch (\InvalidArgumentException | AccessDeniedException) {
            return false;
        }
    }

    public function choices(string $kind, array $scope, int $year, ?EntityId $after): array
    {
        $budget = IsirCoordination::budget();
        if ($kind === 'pursuits') {
            $rows = $this->students->assignments(new EntityId($scope['student_id']), $after, 21);
            $items = [];
            foreach (array_slice($rows, 0, 20) as $row) {
                $a = $this->students->assignment(new EntityId($row['id']));
                $this->programs->verify($a, $budget);
                $items[] = ['id' => $a->id->value, 'program' => $this->students->program($a->programId),
                    'status' => $a->status];
            }
            return ['items' => $items, 'next_after' => count($rows) > 20 ? $rows[19]['id'] : null];
        }
        if ($kind !== 'isir') {
            throw new \InvalidArgumentException();
        }
        $rows = $this->isir->records->forPerson(new EntityId($scope['person_id']));
        if (count($rows) > 40) {
            throw new \Domain\Shared\EventSourcing\HistoryReadLimitException();
        }
        $items = [];
        foreach ($rows as $row) {
            if ($after !== null && $row['application_id'] <= $after->value) {
                continue;
            }
            $r = $this->isir->load(new EntityId($row['application_id']), $budget, lock: false)
            ?? throw new CorruptHistoryException();
            $s = $r['state'];
            $latest = $s['transactions'][$s['latest']];
            if (($s['person']['person_id'] ?? null) === $scope['person_id'] && $latest['year'] === $year) {
                $items[] = ['id' => $r['id'], 'year' => $year, 'number' => $latest['number'],
                    'sai' => $latest['sai'], 'disposition' => $s['disposition']];
            }
        }
        return ['items' => array_slice($items, 0, 20), 'next_after' => count($items) > 20 ? $items[19]['id'] : null];
    }
}
