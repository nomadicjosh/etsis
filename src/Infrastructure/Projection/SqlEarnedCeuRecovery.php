<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\AcademicRecord\Event\EarnedCeusWereDecided;
use Domain\AcademicRecord\Event\InstitutionalCreditWasDropped;
use Domain\AcademicRecord\Service\InstitutionalCreditLedger;
use Domain\AcademicRecord\ValueObject\EarnedCeus;
use Domain\Registration\Service\EnrollmentLedger;
use Domain\Registration\Service\RetainedSectionReader;
use Domain\Registration\ValueObject\SectionPublicationId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

final readonly class SqlEarnedCeuRecovery
{
    private const string TABLE = 'sis_academic_credit_streams';
    private SqlProjectionRecoveryEvidence $evidence;
    private SqlInstitutionalSourceRecovery $source;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        InstitutionalCreditLedger $credits,
        private EnrollmentLedger $enrollments,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
        $this->source = new SqlInstitutionalSourceRecovery($sql, $history, $credits, $enrollments);
    }

    public function run(EntityId $credit, bool $apply, int $limit): string
    {
        if ($limit < 1 || $limit > 2000) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($credit, $apply, $window, $budget): string {
            $receipts = $ceilings = [];
            $input = $this->source->prepare(
                $credit,
                $apply,
                $budget,
                $receipts,
                observe: static function (StoredEvent $stored) use (&$ceilings): void {
                    if (!$stored->event instanceof EarnedCeusWereDecided) {
                        return;
                    }
                    $payload = $stored->event->payload();
                    if (
                        $stored->operation?->value !== $payload['decision_id'] ||
                        $stored->context->correlation?->value !== $payload['decision_id'] ||
                        $stored->context->causation?->value !== $payload['previous_decision_id'] ||
                        $stored->context->origin !== 'command' ||
                        $stored->context->actor === null ||
                        $stored->context->effectiveAt === null ||
                        $stored->context->reason === null
                    ) {
                        throw new CorruptHistoryException();
                    }
                    $ceilings[$payload['award']['offered_milli']] = true;
                },
                checkingEarnedCeus: false,
            );
            if ($input['status'] !== null) {
                return $input['status'];
            }
            $root = $input['academic'];
            $row = $input['binding']['academic_route'];
            $award = $root->earnedCeus();
            if ($award === null) {
                if ($row['earned_ceus'] !== null) {
                    throw new CorruptHistoryException();
                }
                $this->evidence->verifyReceipts($receipts, $budget);
                $this->source->verifyBoundary($credit, $input);
                return 'unrecorded';
            }
            $version = $root->sectionVersion();
            $section = new EntityId($root->section());
            $sectionStream = new StreamReference(new SectionPublicationId($section->value), 'section_publication');
            $anchor = $this->evidence->anchor($sectionStream);
            if ($version === null || isset($receipts[$version])) {
                throw new CorruptHistoryException();
            }
            $definition = new RetainedSectionReader($this->history)->definitions(
                [['section_id' => $section->value, 'version_id' => $version]],
                $budget,
            )[$section->value][$version];
            $offered = $definition['continuing_education']['ceu_milli'] ?? null;
            if ($offered === null || $ceilings !== [$offered => true]) {
                throw new CorruptHistoryException();
            }
            if ($root->credit()['status'] === 'D') {
                if ($award['earned_milli'] !== null) {
                    throw new CorruptHistoryException();
                }
                $this->verifyRemoval($input, $section, $budget);
            }
            $receipts[$version] = ['stream' => $anchor['id'], 'count' => 1];
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $wanted = new EarnedCeus($award)->projectionJson();
            try {
                $changed = !EarnedCeus::same(EarnedCeus::stored($row['earned_ceus'])?->facts, $award);
            } catch (InvalidArgumentException | \JsonException) {
                $changed = true;
            }
            $this->source->verifyBoundary($credit, $input);
            if ($apply && $changed) {
                if ($this->sql->update(self::TABLE, ['earned_ceus' => $wanted], ['id' => $credit->value]) !== 1) {
                    throw new ConcurrentModificationException();
                }
                $input['binding']['academic_route']['earned_ceus'] = $wanted;
            }
            $this->source->verifyBoundary($credit, $input);
            if (
                $this->evidence->anchor($sectionStream) !== $anchor ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function verifyRemoval(array $input, EntityId $section, HistoryReadBudget $budget): void
    {
        $root = $input['academic'];
        $close = $this->enrollments->earlyRemoval(
            $input['enrollment'],
            $input['student'],
            $section,
            new EntityId($root->registrationTermId() ?? $root->credit()['term_id']),
            $budget,
        );
        $drop = $this->history->latest($input['streams'][0]);
        if (
            !$drop?->event instanceof InstitutionalCreditWasDropped ||
            $drop->event->playhead() !== $root->playhead() ||
            $drop->event->payload()['decision_id'] !== $root->decision() ||
            $drop->event->payload()['outcome']['delete_records'] !== true ||
            $close->context->effectiveAt === null || $drop->context->effectiveAt != $close->context->effectiveAt ||
            $close->context->actor === null || $drop->context->actor?->value !== $close->context->actor->value ||
            $close->context->correlation === null ||
            $drop->context->correlation?->value !== $close->context->correlation->value
        ) {
            throw new CorruptHistoryException();
        }
    }
}
