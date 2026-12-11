<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\AcademicRecord\Service\InstitutionalCreditLedger;
use Domain\AcademicRecord\ValueObject\AcademicCreditId;
use Domain\AcademicRecord\ValueObject\EarnedCeus;
use Domain\Registration\Repository\RegistrationRepository;
use Domain\Registration\Repository\SectionVersionRepository;
use Domain\Registration\Service\EnrollmentLedger;
use Domain\Registration\Service\RetainedSectionReader;
use Domain\Registration\ValueObject\EnrollmentHistoryId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlRegistrationRoutingRecovery
{
    private SqlRegistrationRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private RegistrationRepository $registration,
        private SectionVersionRepository $versions,
        private EnrollmentLedger $enrollments,
        private InstitutionalCreditLedger $credits,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlRegistrationRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $enrollment, EntityId $credit, bool $apply, int $limit): string
    {
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($enrollment, $credit, $apply, $window, $budget): string {
            $streams = [
                new StreamReference(new EnrollmentHistoryId($enrollment->value), 'enrollment'),
                new StreamReference(new AcademicCreditId($credit->value), 'academic_credit'),
            ];
            $anchors = array_map($this->evidence->anchor(...), $streams);
            $receipts = [];
            $firstEnrollment = $firstCredit = null;
            $root = $this->enrollments->routingFacts(
                $enrollment,
                $budget,
                static function (StoredEvent $event) use (&$receipts, &$firstEnrollment, $anchors): void {
                    SqlRegistrationRecoveryEvidence::registerReceipt($receipts, $event, $anchors[0]['id']);
                    $firstEnrollment ??= $event;
                },
            );
            $academic = $this->credits->routingFacts(
                $credit,
                $budget,
                static function (StoredEvent $event) use (&$receipts, &$firstCredit, $anchors): void {
                    SqlRegistrationRecoveryEvidence::registerReceipt($receipts, $event, $anchors[1]['id']);
                    $firstCredit ??= $event;
                },
            );
            $facts = $root->facts() ?? throw new CorruptHistoryException();
            $source = $root->source() ?? throw new CorruptHistoryException();
            $award = $academic->credit() ?? throw new CorruptHistoryException();
            $seat = $root->seat() ?? throw new CorruptHistoryException();
            if ($root->provenance() !== 'registered' || $academic->provenance() !== 'registration') {
                return 'unsupported_scope';
            }
            if (
                $root->playhead() !== (int) $anchors[0]['version'] ||
                $academic->playhead() !== (int) $anchors[1]['version'] ||
                $firstEnrollment === null || $firstCredit === null ||
                $firstEnrollment->operation?->value !== $enrollment->value ||
                $firstCredit->operation?->value !== $credit->value ||
                $firstCredit->context->correlation?->value !== $enrollment->value ||
                $firstCredit->context->causation?->value !== $enrollment->value ||
                $firstCredit->context->actor?->value !== $firstEnrollment->context->actor?->value ||
                $firstCredit->context->effectiveAt != $firstEnrollment->context->effectiveAt ||
                ($firstCredit->event->metadata()['section_version_id'] ?? null) !==
                    ($firstEnrollment->event->metadata()['section_version_id'] ?? null) ||
                $facts['id'] !== $enrollment->value || $award['id'] !== $credit->value ||
                $award['source_id'] !== $enrollment->value || $award['student_id'] !== $facts['student_id'] ||
                $award['term_id'] !== $facts['term_id'] || $academic->section() !== $facts['section_id'] ||
                $academic->registrationCourseId() !== $source['course_id'] ||
                $academic->registrationCourseVersion() !== $source['course_version_id'] ||
                $academic->sectionVersion() !== $root->sectionVersion() ||
                $academic->creditChoice()?->values() !== $root->creditChoice()?->values() ||
                ($award['status'] === 'D') !== ($facts['status'] === 'D')
            ) {
                throw new CorruptHistoryException();
            }

            $student = new EntityId($facts['student_id']);
            $sectionId = new EntityId($facts['section_id']);
            $person = $this->evidence->row('sis_students', $student->value)['person_id']
                ?? throw new CorruptHistoryException();
            if ($apply) {
                $this->registration->lockStudent($student);
                $this->registration->lockPerson(new EntityId($person));
                $this->registration->lockSection($sectionId);
            }
            $section = $this->evidence->row('sis_sections', $sectionId->value);
            if (($section['term_id'] ?? null) !== $facts['term_id']) {
                throw new CorruptHistoryException();
            }
            $publications = array_unique(array_filter([
                $firstEnrollment->event->metadata()['section_version_id'] ?? null,
                $root->sectionVersion(),
            ], 'is_string'));
            if ($publications !== []) {
                $this->verifyPublications($sectionId, $publications, $budget);
            }
            $receiptStamp = $this->evidence->verifyReceipts($receipts, $budget);

            $current = $this->checkCurrentScope($facts, $award);
            $seatAdjustment = (int) in_array($facts['status'], ['A', 'N'], true)
                - (int) in_array($current[0]['status'] ?? null, ['A', 'N'], true);
            $expected = [
                'sis_registration_streams' => [
                    'id' => $enrollment->value, 'student_id' => $student->value, 'section_id' => $sectionId->value,
                    'term_id' => $facts['term_id'], 'last_sequence' => $seat['sequence'],
                ],
                'sis_academic_credit_streams' => [
                    'id' => $credit->value, 'enrollment_id' => $enrollment->value, 'student_id' => $student->value,
                    'section_id' => $sectionId->value,
                    'earned_ceus' => $this->earnedCeuProjection($academic->earnedCeus()),
                ],
                'sis_enrollment_section_versions' => $root->sectionVersion() === null ? null : [
                    'id' => $enrollment->value, 'publication_id' => $root->sectionVersion(),
                    'selected_credits_milli' => $root->creditChoice()?->milli,
                ],
            ];
            $ids = [
                'sis_registration_streams' => $enrollment->value,
                'sis_academic_credit_streams' => $credit->value,
                'sis_enrollment_section_versions' => $enrollment->value,
            ];
            $before = [];
            $changed = false;
            foreach ($expected as $table => $wanted) {
                $before[$table] = $this->evidence->row($table, $ids[$table]);
                if (!$this->same($before[$table], $wanted)) {
                    $changed = true;
                }
            }
            $this->verifyCreditClaim($enrollment, $credit);
            $decisions = array_column($root->decisions(), null, 'id');
            if (count($decisions) !== $root->playhead()) {
                throw new CorruptHistoryException();
            }
            $decisionBefore = $this->decisionInventory($enrollment, $decisions, $budget);
            $changedDecisions = array_filter(
                $decisions,
                fn(array $row): bool => !$this->same($decisionBefore[$row['id']], $row),
            );
            $changed = $changed || $changedDecisions !== [];
            if ($apply && $changed) {
                if (
                    $receiptStamp !== $this->evidence->receiptStamp($receipts, $budget) ||
                    $anchors !== array_map($this->evidence->anchor(...), $streams)
                ) {
                    throw new ConcurrentModificationException('The routing source changed.');
                }
                foreach ($expected as $table => $wanted) {
                    $this->replace($table, $ids[$table], $before[$table], $wanted);
                }
                if ($decisionBefore !== $this->decisionInventory($enrollment, $decisions, $budget)) {
                    throw new ConcurrentModificationException('The decision index changed.');
                }
                // Delete changed owned slots first so crossed sequence numbers do not conflict transiently.
                foreach ($changedDecisions as $id => $row) {
                    if ($decisionBefore[$id] !== null) {
                        $this->replace('sis_registration_decisions', $id, $decisionBefore[$id], null);
                    }
                }
                foreach ($changedDecisions as $id => $row) {
                    $budget->checkTime();
                    $this->replace('sis_registration_decisions', $id, null, $row);
                }
            }
            foreach ($expected as $table => $wanted) {
                if (!$this->same($this->evidence->row($table, $ids[$table]), $apply ? $wanted : $before[$table])) {
                    throw new ConcurrentModificationException('The registration route changed.');
                }
            }
            $endDecisions = $this->decisionInventory($enrollment, $decisions, $budget);
            foreach ($decisions as $id => $decision) {
                if (!$this->same($endDecisions[$id], $apply ? $decision : $decisionBefore[$id])) {
                    throw new ConcurrentModificationException('The decision index changed.');
                }
            }
            if ($apply || !$changed) {
                $this->enrollments->verifyRoutingSeatInventory($enrollment, $sectionId, $budget, $seatAdjustment);
                $this->credits->recoveryFacts($credit, $budget);
            }
            $this->verifyCreditClaim($enrollment, $credit);
            if (
                $anchors !== array_map($this->evidence->anchor(...), $streams) ||
                $receiptStamp !== $this->evidence->receiptStamp($receipts, $budget) ||
                $current !== $this->checkCurrentScope($facts, $award) ||
                $section !== $this->evidence->row('sis_sections', $sectionId->value) ||
                $person !== ($this->evidence->row('sis_students', $student->value)['person_id'] ?? null) ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException('The routing recovery boundary changed.');
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    /** @param array<string> $publications */
    private function verifyPublications(EntityId $section, array $publications, HistoryReadBudget $budget): void
    {
        $protected = new RetainedSectionReader($this->history)->publications(array_values(array_map(
            static fn(string $version): array => ['section_id' => $section->value, 'version_id' => $version],
            $publications,
        )), $budget)[$section->value];
        foreach ($publications as $id) {
            $projection = $this->versions->find(new EntityId($id));
            if (
                $projection === null || $projection->section->value !== $section->value ||
                $projection->fingerprint() !== $protected[$id]->fingerprint()
            ) {
                throw new CorruptHistoryException();
            }
        }
    }

    private function checkCurrentScope(array $facts, array $award): array
    {
        $current = [
            $this->evidence->row('sis_enrollments', $facts['id']),
            $this->evidence->row('sis_academic_credits', $award['id']),
        ];
        $scope = [
            ['student_id', 'section_id', 'term_id'],
            ['student_id', 'source_id', 'term_id', 'credit_type'],
        ];
        foreach ($scope as $i => $keys) {
            $recorded = $i === 0 ? $facts : $award;
            if (
                $current[$i] !== null && ($recorded['status'] === 'D' ||
                !$this->same($current[$i], array_intersect_key($recorded, array_flip($keys))))
            ) {
                throw new CorruptHistoryException();
            }
        }
        return $current;
    }

    private function verifyCreditClaim(EntityId $enrollment, EntityId $credit): void
    {
        $claims = $this->sql->rows('sis_academic_credit_streams', ['enrollment_id' => $enrollment->value], 2);
        if (count($claims) > 1 || ($claims !== [] && $claims[0]['id'] !== $credit->value)) {
            throw new CorruptHistoryException();
        }
    }

    private function decisionInventory(EntityId $enrollment, array $expected, HistoryReadBudget $budget): array
    {
        if (count($expected) >= 1000) {
            throw new HistoryReadLimitException();
        }
        $owned = $this->sql->rows('sis_registration_decisions', ['enrollment_id' => $enrollment->value], 1000);
        if (count($owned) === 1000) {
            throw new HistoryReadLimitException();
        }
        foreach ($owned as $row) {
            if (!isset($expected[$row['id']])) {
                throw new CorruptHistoryException();
            }
        }
        $result = [];
        foreach ($expected as $id => $decision) {
            $budget->checkTime();
            $row = $this->evidence->row('sis_registration_decisions', $id);
            if ($row !== null && $row['enrollment_id'] !== $enrollment->value) {
                throw new CorruptHistoryException();
            }
            $slot = $this->sql->rows('sis_registration_decisions', [
                'section_id' => $decision['section_id'], 'sequence' => $decision['sequence'],
            ], 2);
            if (count($slot) > 1 || ($slot !== [] && !isset($expected[$slot[0]['id']]))) {
                throw new CorruptHistoryException();
            }
            $result[$id] = $row;
        }
        return $result;
    }

    private function replace(string $table, string $id, ?array $before, ?array $after): void
    {
        if ($this->evidence->row($table, $id) !== $before) {
            throw new ConcurrentModificationException('A routing index row changed.');
        }
        if ($this->same($before, $after)) {
            return;
        }
        if ($after === null) {
            $count = $this->sql->execute('DELETE FROM ' . $this->sql->quote($table)
                . ' WHERE ' . $this->sql->quote('id') . ' = ?', [$id]);
        } elseif ($before === null) {
            $this->sql->insert($table, $after);
            return;
        } else {
            $count = $this->sql->update($table, $after, ['id' => $id]);
        }
        if ($count !== 1) {
            throw new ConcurrentModificationException('A routing index row changed.');
        }
    }

    private function earnedCeuProjection(?array $award): ?string
    {
        return $award === null ? null : new EarnedCeus($award)->projectionJson();
    }

    private function same(?array $actual, ?array $expected): bool
    {
        if ($actual === null || $expected === null) {
            return $actual === $expected;
        }
        foreach ($expected as $key => $value) {
            if (!array_key_exists($key, $actual)) {
                return false;
            }
            if ($key === 'earned_ceus') {
                try {
                    $oldAward = EarnedCeus::stored($actual[$key])?->facts;
                    $newAward = EarnedCeus::stored($value)?->facts;
                    if (!EarnedCeus::same($oldAward, $newAward)) {
                        return false;
                    }
                } catch (\InvalidArgumentException | \JsonException | \TypeError) {
                    return false;
                }
                continue;
            }
            if ($value === null ? $actual[$key] !== null : (string) $actual[$key] !== (string) $value) {
                return false;
            }
        }
        return true;
    }
}
