<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\ValueObject\IsirCoordinationSnapshot;
use Domain\Aid\ValueObject\PellScheduledAward;
use Domain\Aid\ValueObject\PellPriorTerms;
use Domain\Aid\ValueObject\PellYearReview;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;
use Domain\Student\Service\StudentProgramStatusLedger;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Protected internal source reader. EligibilityService owns authorization, locks and response minimization. */
final readonly class EligibilitySources
{
    public function __construct(
        private IsirLedger $isir,
        private IsirCoordination $coordination,
        private StudentRecordRepository $students,
        private StudentProgramStatusLedger $programs,
        private SapOutcomeService $sap,
        private Clock $clock,
        private EligibilityLedger $eligibility,
    ) {
    }

    public static function budget(): HistoryReadBudget
    {
        return new HistoryReadBudget(maximumEvents: 6000, maximumBytes: 8388608, maximumMilliseconds: 4000);
    }

    public function capture(array $input, array $scope, ?HistoryReadBudget $budget = null): array
    {
        $budget ??= self::budget();
        $assignment = $this->students->assignment(new EntityId($input['pursuit_id']));
        if ($assignment->studentId->value !== $scope['student_id']) {
            throw new AccessDeniedException();
        }
        $pursuit = $this->programs->documentContext($assignment, $budget);
        $id = new EntityId($input['source_id']);
        $record = $this->isir->load($id, $budget, lock: false) ?? throw new RecordNotFoundException();
        $state = $record['state'];
        $latest = $state['transactions'][$state['latest']];
        if (($state['person']['person_id'] ?? null) !== $scope['person_id'] || $latest['year'] !== $input['year']) {
            throw new AccessDeniedException();
        }
        if (
            $state['person']['identity_version'] !== $scope['identity'][0] ||
            $state['person']['institutional_id'] !== $scope['identity'][1] ||
            $state['person']['given_name'] !== $scope['identity'][2] ||
            $state['person']['family_name'] !== $scope['identity'][3] ||
            $latest['processed_on'] > $this->clock->now()->format('Y-m-d')
        ) {
            throw new \InvalidArgumentException(trans('Refresh and review the actual ISIR person match first.'));
        }
        $related = $this->coordination->collect(new EntityId($scope['person_id']), $id, $budget);
        $summary = $this->coordination->summary($state, $related);
        $last = $record['history'][count($record['history']) - 1];
        return [
            'pursuit' => $pursuit, 'identity_version' => $scope['identity'][0],
            'isir' => [
                'id' => $id->value, 'version' => $record['version'], 'event_id' => $last['event_id'],
                'source_hash' => LedgerSchema::hash($state), 'person_id' => $scope['person_id'],
                'year' => $latest['year'], 'number' => $latest['number'], 'intake_ready' => $summary['intake_ready'],
                'disposition' => $state['disposition'], 'coordination' => $related['snapshot'],
            ],
            'sap' => $this->sap->eligibilitySource(SapOutcomeLedger::studentId($assignment->id), $budget),
        ];
    }

    public function verify(array $definition, HistoryReadBudget $budget): void
    {
        $assignment = $this->students->assignment(new EntityId($definition['pursuit_id']));
        $context = $this->programs->documentContext($assignment, $budget);
        $saved = $definition['sources'];
        if (
            $assignment->studentId->value !== $definition['student_id'] ||
            $assignment->programId->value !== $definition['program']['id'] ||
            $context['stream_version'] < $saved['pursuit']['stream_version'] ||
            ($saved['pursuit']['source'] !== null &&
                LedgerSchema::hash([$context['source']]) !== LedgerSchema::hash([$saved['pursuit']['source']]))
        ) {
            throw new CorruptHistoryException();
        }
        $state = $this->verifyIsir($saved['isir'], $definition['person_id'], $budget);
        $recalculation = $definition['pell_review']['recalculation'] ?? null;
        if ($recalculation !== null) {
            $state = $this->verifyIsir($recalculation['isir'], $definition['person_id'], $budget);
            $yearReview = $recalculation['year_review'] ?? null;
            if ($yearReview !== null) {
                $records = [];
                foreach ($yearReview['inventory'] as $position) {
                    $record = $this->eligibility->load(new EntityId($position['id']), $budget)
                    ?? throw new CorruptHistoryException();
                    $item = $record['history'][$position['version'] - 1] ?? throw new CorruptHistoryException();
                    $d = $item['definition'];
                    if (
                        $item['event_id'] !== $position['event_id'] ||
                        LedgerSchema::hash($d) !== $position['source_hash'] ||
                        $d['student_id'] !== $definition['student_id'] ||
                        $d['person_id'] !== $definition['person_id'] ||
                        $d['year'] !== $definition['year']
                    ) {
                        throw new CorruptHistoryException();
                    }
                    $records[] = ['id' => $record['id'], 'version' => $item['version'], 'definition' => $d];
                }
                if (PellYearReview::targets($records) !== $yearReview['case_ids']) {
                    throw new CorruptHistoryException();
                }
            }
        }
        $scheduled = $definition['pell_review']['scheduled_review'] ?? null;
        if (
            $scheduled !== null && LedgerSchema::hash([$scheduled['source']]) !== LedgerSchema::hash([
                PellScheduledAward::source($state['transactions'][$state['latest']]),
            ])
        ) {
            throw new CorruptHistoryException();
        }
        if ($saved['sap'] !== null) {
            $actual = $this->sap->eligibilitySource(
                new EntityId($saved['sap']['id']),
                $budget,
                $saved['sap']['version']
            );
            if (
                $actual === null || LedgerSchema::hash(array_diff_key($actual, ['current' => true])) !==
                LedgerSchema::hash(array_diff_key($saved['sap'], ['current' => true]))
            ) {
                throw new CorruptHistoryException();
            }
        }
        $prior = $definition['pell_review']['payment_review']['prior_reviews'] ?? null;
        if (
            $prior !== null && LedgerSchema::hash($prior) !== LedgerSchema::hash($this->priorTerms(
                PellPriorTerms::requests($prior),
                $definition,
                false,
                $budget
            ))
        ) {
            throw new CorruptHistoryException();
        }
    }

    private function verifyIsir(array $source, string $person, HistoryReadBudget $budget): array
    {
        $r = $this->isir->load(new EntityId($source['id']), $budget, lock: false)
        ?? throw new CorruptHistoryException();
        $state = $this->isir->stateBefore($r['history'], $source['version']);
        if (
            ($r['history'][$source['version'] - 1]['event_id'] ?? null) !== $source['event_id'] ||
            LedgerSchema::hash($state) !== $source['source_hash'] ||
            ($state['person']['person_id'] ?? null) !== $person
        ) {
            throw new CorruptHistoryException();
        }
        foreach ($source['coordination']['sources'] as $reference) {
            $related = $this->isir->load(new EntityId($reference['id']), $budget, lock: false)
            ?? throw new CorruptHistoryException();
            if (
                ($related['history'][$reference['version'] - 1]['event_id'] ?? null) !== $reference['event_id'] ||
                IsirCoordinationSnapshot::basis($this->isir->stateBefore($related['history'], $reference['version']))
                    !== $reference['source_hash']
            ) {
                throw new CorruptHistoryException();
            }
        }
        return $state;
    }

    public function priorTerms(
        array $requests,
        array $general,
        bool $current,
        ?HistoryReadBudget $budget = null
    ): array {
        if (!array_is_list($requests) || count($requests) > 2) {
            throw new \InvalidArgumentException();
        }
        $budget ??= self::budget();
        $sources = [];
        foreach ($requests as $request) {
            LedgerSchema::keys($request, ['id', 'version', 'paid_minor', 'reference']);
            if (
                !is_int($request['version']) || $request['version'] < 1 || $request['version'] > 64 ||
                !is_int($request['paid_minor']) || $request['paid_minor'] < 0 || $request['paid_minor'] > 99999999
            ) {
                throw new \InvalidArgumentException();
            }
            $id = new EntityId($request['id']);
            if (
                $id->value === EligibilityLedger::id(
                    new EntityId($general['pursuit_id']),
                    $general['year'],
                    new EntityId($general['period']['id'])
                )->value
            ) {
                throw new \InvalidArgumentException();
            }
            $record = $this->eligibility->load($id, $budget) ?? throw new RecordNotFoundException();
            if ($current && $record['version'] !== $request['version']) {
                throw new ConcurrentModificationException();
            }
            $item = $record['history'][$request['version'] - 1] ?? throw new RecordNotFoundException();
            $definition = $item['definition'];
            foreach (['student_id', 'person_id', 'pursuit_id', 'year'] as $key) {
                if ($definition[$key] !== $general[$key]) {
                    throw new AccessDeniedException();
                }
            }
            $priorScheduled = $definition['pell_review']['scheduled_review'] ?? null;
            $currentScheduled = $general['pell_review']['scheduled_review'];
            if (
                $priorScheduled === null || LedgerSchema::hash([
                $priorScheduled['source'], $priorScheduled['rules'],
                ]) !== LedgerSchema::hash([$currentScheduled['source'], $currentScheduled['rules']])
            ) {
                throw new \InvalidArgumentException(trans(
                    'Complete required award-year recalculations before selecting earlier term reviews.'
                ));
            }
            $source = PellPriorTerms::snapshot(
                ['id' => $id->value] + $item,
                $request['paid_minor'],
                $request['reference']
            );
            $this->verify($definition, $budget);
            $sources[] = $source;
        }
        usort($sources, static fn(array $a, array $b): int => strcmp(
            $a['period']['starts_on'],
            $b['period']['starts_on']
        ));
        PellPriorTerms::validate($sources, $general);
        return $sources;
    }

    public function scheduledSource(array $source, ?HistoryReadBudget $budget = null): ?array
    {
        $record = $this->isir->load(new EntityId($source['id']), $budget ?? self::budget(), lock: false)
        ?? throw new CorruptHistoryException();
        $state = $this->isir->stateBefore($record['history'], $source['version']);
        if (
            ($record['history'][$source['version'] - 1]['event_id'] ?? null) !== $source['event_id'] ||
            LedgerSchema::hash($state) !== $source['source_hash']
        ) {
            throw new CorruptHistoryException();
        }
        return PellScheduledAward::source($state['transactions'][$state['latest']]);
    }

    public function current(array $definition, array $scope, ?HistoryReadBudget $budget = null): bool
    {
        try {
            $budget ??= self::budget();
            $sources = $this->capture([
                'pursuit_id' => $definition['pursuit_id'], 'source_id' => $definition['sources']['isir']['id'],
                'year' => $definition['year'],
            ], $scope, $budget);
            $prior = $definition['pell_review']['payment_review']['prior_reviews'] ?? null;
            return LedgerSchema::hash($sources) === LedgerSchema::hash($definition['sources']) &&
            ($prior === null || LedgerSchema::hash($prior) === LedgerSchema::hash($this->priorTerms(
                PellPriorTerms::requests($prior),
                $definition,
                true,
                $budget
            )));
        } catch (
            InvalidArgumentException | AccessDeniedException | RecordNotFoundException | ConcurrentModificationException
        ) {
            return false;
        }
    }

    public function isirChoices(array $scope, int $year, ?EntityId $after = null): array
    {
        $budget = self::budget();
        $items = [];
        $rows = $this->isir->records->forPerson(new EntityId($scope['person_id']));
        if (count($rows) > 40) {
            throw new \Domain\Shared\EventSourcing\HistoryReadLimitException();
        }
        foreach ($rows as $row) {
            $id = $row['application_id'];
            $record = $this->isir->load(new EntityId($id), $budget, lock: false)
            ?? throw new CorruptHistoryException();
            $state = $record['state'];
            $latest = $state['transactions'][$state['latest']];
            if (
                ($state['person']['person_id'] ?? null) === $scope['person_id'] && $latest['year'] === $year &&
                ($after === null || strcmp($id, $after->value) > 0)
            ) {
                $items[] = ['id' => $id, 'year' => $year, 'number' => $latest['number'],
                    'disposition' => $state['disposition']];
            }
        }
        return $items;
    }
}
