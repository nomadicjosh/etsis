<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Admissions\Event\AdmissionOfferWasRecorded;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Admissions\Service\AdmissionDecisionLedger;
use Domain\Admissions\ValueObject\AdmissionDecisionId;
use Domain\Admissions\ValueObject\MatriculationId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlApplicationRevisionRepository;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

final readonly class SqlApplicationArtifactsRecovery
{
    private const string REVISIONS = 'sis_application_revisions';
    private const string SUBMISSIONS = 'sis_form_submissions';
    private const string REVISION_COPIES = 'sis_application_revision_copies';
    private const string SUBMISSION_COPIES = 'sis_form_submission_copies';
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        HistoricalEventStore $history,
        private AdmissionsRepository $applications,
        private AdmissionDecisionLedger $ledger,
        private SqlApplicationRevisionRepository $revisions,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $id, bool $apply, int $limit): string
    {
        if ($limit < 1 || $limit > 2000) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($id, $apply, $window, $budget): string {
            $route = $this->evidence->row('sis_applications', $id->value);
            if ($route === null) {
                return 'not_found';
            }
            $person = new EntityId($route['person_id']);
            if ($apply) {
                $this->applications->lockPerson($person);
                $this->applications->lockApplication($id);
            }
            if ($this->evidence->row('sis_applications', $id->value) !== $route) {
                throw new ConcurrentModificationException();
            }
            $identity = $this->evidence->row('sis_persons', $person->value) ?? throw new CorruptHistoryException();
            $streams = [
                'admission_decision' => new StreamReference(new AdmissionDecisionId($id->value), 'admission_decision'),
                'matriculation' => new StreamReference(new MatriculationId($id->value), 'matriculation'),
            ];
            $anchors = array_map($this->anchor(...), $streams);
            $receipts = $plan = [];
            $app = $this->applications->application($id);
            $inspection = $this->ledger->inspect(
                $app,
                $budget,
                static function (StoredEvent $event, string $type) use (&$receipts, $anchors): void {
                    $stream = $anchors[$type]['id'] ?? throw new CorruptHistoryException();
                    if ($event->event instanceof AdmissionOfferWasRecorded) {
                        $payload = $event->event->payload();
                        if (
                            $event->operation?->value !== $payload['operation_id'] ||
                            $event->context->correlation?->value !== $payload['operation_id'] ||
                            $event->context->origin !== 'command' || $event->context->actor === null ||
                            $event->context->reason === null ||
                            ($payload['channel'] === 'applicant' &&
                                $event->context->actor->value !== $payload['offer']['owner_id'])
                        ) {
                            throw new CorruptHistoryException();
                        }
                    }
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $event, $stream);
                },
                function (EntityId $revision) use (&$plan): array {
                    $id = $revision->value;
                    if (isset($plan[self::REVISIONS][$id])) {
                        throw new CorruptHistoryException();
                    }
                    $before = $this->evidence->row(self::REVISIONS, $id);
                    $copy = $this->evidence->row(self::REVISION_COPIES, $id);
                    $source = $copy ?? $before ?? throw new CorruptHistoryException();
                    $record = $this->revisions->retainedSubmission($source);
                    $wanted = array_intersect_key($record, array_flip([
                        'id', 'application_id', 'owner_user_id', 'status', 'version',
                    ])) + ['sealed_data' => $source['sealed_data']];
                    if ($before !== null && $before['application_id'] !== $wanted['application_id']) {
                        throw new CorruptHistoryException();
                    }
                    $plan[self::REVISIONS][$id] = ['before' => $before, 'wanted' => $wanted, 'copy' => $copy];
                    return $record;
                },
                function (array $birth, EntityId $actor) use (&$plan): ?array {
                    $reference = $birth['source']['submission'];
                    if ($reference === null) {
                        return null;
                    }
                    $id = $reference['id'];
                    $application = $birth['application']['id'];
                    $before = $this->evidence->row(self::SUBMISSIONS, $id);
                    $copy = $this->evidence->row(self::SUBMISSION_COPIES, $id);
                    $this->assertSubmissionClaim($application, $id);
                    if ($before !== null && $before['application_id'] !== $application) {
                        throw new CorruptHistoryException();
                    }
                    $sealed = $copy['sealed_data'] ?? $before['encrypted_answers'] ?? throw new CorruptHistoryException();
                    $wanted = [
                        'id' => $id,
                        'form_id' => $reference['form_id'],
                        'application_id' => $application,
                        'owner_user_id' => $actor->value,
                        'encrypted_answers' => $sealed,
                        'fingerprint' => $reference['fingerprint'],
                    ];
                    $plan[self::SUBMISSIONS][$id] = ['before' => $before, 'wanted' => $wanted, 'copy' => $copy];
                    return $wanted;
                },
            );
            if (
                (int) ($anchors['admission_decision']['version'] ?? 0) !== $inspection['decision_position'] ||
                (int) ($anchors['matriculation']['version'] ?? 0) !== $inspection['matriculation_position']
            ) {
                throw new CorruptHistoryException();
            }
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $changed = false;
            foreach ($plan as $table => $items) {
                $copyTable = $table === self::SUBMISSIONS ? self::SUBMISSION_COPIES : self::REVISION_COPIES;
                foreach ($items as $artifact => $item) {
                    $budget->checkTime();
                    $scope = [$table => $item];
                    $changed = $repair->changed($scope) || $changed;
                    if ($apply) {
                        $repair->apply($scope);
                    } elseif ($this->evidence->row($table, $artifact) !== $item['before']) {
                        throw new ConcurrentModificationException();
                    }
                    if ($this->evidence->row($copyTable, $artifact) !== $item['copy']) {
                        throw new ConcurrentModificationException();
                    }
                    if ($table === self::SUBMISSIONS) {
                        $this->assertSubmissionClaim($id->value, $artifact);
                    }
                }
            }
            if (
                $this->evidence->row('sis_applications', $id->value) !== $route ||
                $this->evidence->row('sis_persons', $person->value) !== $identity ||
                array_map($this->anchor(...), $streams) !== $anchors ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            if ($inspection['decision_position'] === 0 && $inspection['matriculation_position'] === 0) {
                return 'unrecorded';
            }
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function assertSubmissionClaim(string $application, string $submission): void
    {
        $claims = $this->sql->rows(self::SUBMISSIONS, ['application_id' => $application], 2);
        if ($claims !== [] && array_column($claims, 'id') !== [$submission]) {
            throw new CorruptHistoryException();
        }
    }

    private function anchor(StreamReference $stream): ?array
    {
        $rows = $this->sql->rows('sis_history_streams', [
            'stream_type' => $stream->type, 'aggregate_id' => (string) $stream->aggregateId,
        ], 1);
        return $rows === [] ? null : $this->evidence->anchor($stream);
    }
}
