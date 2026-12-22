<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\Service\IsirAuthority;
use Domain\Aid\Service\IsirCaseService;
use Domain\Aid\ValueObject\IsirSchema;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\IsirFixture;

final class IsirResolutionTest extends TestCase
{
    private function context(bool $cFlag = true, array $changes = []): array
    {
        require_once dirname(__DIR__) . '/Support/IsirFixture.php';
        $f = new IsirFixture();
        $source = array_replace($f::source(), ['c_flag' => $cFlag], $changes);
        $id = IsirSchema::id($source);
        $f->service->receive($source);
        $f->decide($id, 1, 'matched', $f->person->institutionalId->value);
        return [$f, $id, $f->verification(), $source];
    }

    private function input(array $extra = []): array
    {
        return $extra + ['acted_on' => '2026-08-10', 'reference' => 'FICTIONAL.CASE'];
    }

    private function save(IsirCaseService $service, EntityId $id, string $action, array $input): array
    {
        $v = $service->show($id)['version'];
        $reason = 'Fictional documented evidence review.';
        $r = $service->review($id, $v, $action, $input, $reason, true);
        return $service->confirm(
            $id,
            $v,
            $action,
            $input,
            $reason,
            true,
            new EntityId($r['operation_id']),
            $r['review_token']
        );
    }

    private function open(IsirCaseService $service, EntityId $id): string
    {
        $this->save($service, $id, 'conflict_opened', $this->input([
            'title' => 'Fictional eligibility discrepancy',
        ]));
        return $service->show($id)['resolution_summary']['issues'][0]['issue_id'];
    }

    private function decide(IsirCaseService $service, EntityId $id, string $issue, string $decision): void
    {
        $this->save($service, $id, 'conflict_decided', $this->input(['issue_id' => $issue, 'decision' => $decision]));
    }

    public function testIssueResolutionSourceReviewAndIntakeCompletionRetainOriginalFlagsAndEarlierDecisions(): void
    {
        [$f, $id, $service, $source] = $this->context();
        $issue = $this->open($service, $id);
        self::assertContains('conflicts', $service->show($id)['resolution_summary']['blockers']);
        $this->decide($service, $id, $issue, 'resolved');
        self::assertFalse($service->show($id)['resolution_summary']['intake_ready']);
        $this->save($service, $id, 'source_clearance', $this->input(['c_resolved' => true]));
        $r = $service->show($id);
        self::assertTrue($r['resolution_summary']['intake_ready']);
        self::assertTrue($r['state']['transactions'][1]['c_flag']);
        self::assertSame(LedgerSchema::hash($source), LedgerSchema::hash($r['state']['transactions'][1]));
        $f->decide($id, $r['version'], 'reviewed', 'reviewed');
        $this->decide($service, $id, $issue, 'reopened');
        $r = $service->show($id);
        self::assertFalse($r['resolution_summary']['intake_ready']);
        self::assertSame('pending', $r['state']['disposition']);
        self::assertCount(1, $r['resolution_summary']['clearances']);
        self::assertSame('resolved', $r['history'][3]['data']['decision']);
        self::assertSame('reopened', $r['history'][6]['data']['decision']);
    }

    public function testCaseActionThroughTheBusesReadsBackItsReceiptWithoutRecording(): void
    {
        require_once dirname(__DIR__) . '/Support/ServiceBuses.php';
        [$f, $id, $service] = $this->context();
        $buses = new \ServiceBuses($service);
        $v = $service->show($id)['version'];
        $input = $this->input(['title' => 'Fictional bus-dispatched discrepancy']);
        $reason = 'Fictional documented evidence review.';
        $r = $buses->queries()->execute(
            new \Domain\Aid\Query\ReviewIsirCaseActionQuery($id, $v, 'conflict_opened', $input, $reason, true),
        );
        $values = [$id, $v, 'conflict_opened', $input, $reason, true, new EntityId($r['operation_id']),
            $r['review_token']];
        $audit = count($f->sis->sql->rows('sis_audit'));
        try {
            $buses->queries()->execute(new \Domain\Aid\Query\RecordedIsirCaseActionQuery(...$values));
            self::fail('An unrecorded case action was read back.');
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
            self::assertCount($audit, $f->sis->sql->rows('sis_audit'));
        }
        $buses->commands()->execute(new \Domain\Aid\Command\RecordIsirCaseActionCommand(...$values));
        $audit = count($f->sis->sql->rows('sis_audit'));
        $events = count($f->sis->sql->rows('sis_history_events'));
        $receipt = $buses->queries()->execute(new \Domain\Aid\Query\RecordedIsirCaseActionQuery(...$values));
        self::assertSame($v + 1, $receipt['version']);
        self::assertSame($receipt, $service->confirm(...$values));
        self::assertCount($audit, $f->sis->sql->rows('sis_audit'));
        self::assertCount($events, $f->sis->sql->rows('sis_history_events'));
        $this->expectException(AccessDeniedException::class);
        $values[4] = 'A different fictional reason.';
        $buses->queries()->execute(new \Domain\Aid\Query\RecordedIsirCaseActionQuery(...$values));
    }

    public function testUnselectedCleanSourcesStillBlockOnKnownConflictsUntilFreshReview(): void
    {
        [$f, $id, $service] = $this->context(false);
        self::assertTrue($service->show($id)['resolution_summary']['intake_ready']);
        self::assertArrayNotHasKey('resolution', $service->show($id)['state']);
        $issue = $this->open($service, $id);
        try {
            $f->decide($id, 3, 'reviewed', 'reviewed');
            self::fail('Open conflict permitted intake completion.');
        } catch (\InvalidArgumentException) {
            self::assertSame(3, $service->show($id)['version']);
        }
        $this->decide($service, $id, $issue, 'resolved');
        self::assertContains('clearance_required', $service->show($id)['resolution_summary']['blockers']);
        $this->save($service, $id, 'source_clearance', $this->input(['c_resolved' => false]));
        self::assertTrue($service->show($id)['resolution_summary']['intake_ready']);
    }

    public function testVoidingIncorrectIssueRetainsItsOriginalAssociationAndIsTerminal(): void
    {
        [$f, $id, $service] = $this->context(false);
        $issue = $this->open($service, $id);
        $this->decide($service, $id, $issue, 'voided');
        $r = $service->show($id);
        self::assertTrue($r['resolution_summary']['intake_ready']);
        self::assertSame('voided', $r['resolution_summary']['issues'][0]['status']);
        self::assertSame($f->person->id->value, $r['history'][2]['data']['person_id']);
        $this->expectException(\InvalidArgumentException::class);
        $this->decide($service, $id, $issue, 'reopened');
    }

    public function testSourceCompletionCannotBypassRejectsMissingSaiProcessingActionOrVerification(): void
    {
        foreach (
            [['rejects' => ['13']], ['sai' => null], ['status' => 'Processed with Action Required'],
            ['verification' => 'V1']] as $change
        ) {
            [$f, $id, $service] = $this->context(true, $change);
            try {
                $this->save($service, $id, 'source_clearance', $this->input(['c_resolved' => true]));
                self::fail('A federal source condition was bypassed.');
            } catch (\InvalidArgumentException) {
                self::assertSame(2, $service->show($id)['version']);
            }
        }
    }

    public function testCFlagReviewRequiresAnExplicitAttestationAndUnresolvedIssuesStillBlock(): void
    {
        [$f, $id, $service] = $this->context();
        try {
            $this->save($service, $id, 'source_clearance', $this->input(['c_resolved' => false]));
            self::fail('Missing C-flag attestation was accepted.');
        } catch (\InvalidArgumentException) {
            self::assertSame(2, $service->show($id)['version']);
        }
        $this->open($service, $id);
        $this->expectException(\InvalidArgumentException::class);
        $this->save($service, $id, 'source_clearance', $this->input(['c_resolved' => true]));
    }

    public function testSubsequentSourceAndRematchingRequireFreshReviewButOlderArrivalsDoNot(): void
    {
        [$f, $id, $service, $source] = $this->context();
        $this->save($service, $id, 'source_clearance', $this->input(['c_resolved' => true]));
        $new = array_replace($source, ['number' => 3,
            'transaction_uuid' => 'aaaaaaaa-bbbb-cccc-dddd-000000000003']);
        $f->service->receive($new);
        self::assertNull($service->show($id)['resolution_summary']['current_clearance']);
        $this->save($service, $id, 'source_clearance', $this->input(['c_resolved' => true]));
        $old = array_replace($source, ['number' => 2,
            'transaction_uuid' => 'aaaaaaaa-bbbb-cccc-dddd-000000000002']);
        $f->service->receive($old);
        self::assertTrue($service->show($id)['resolution_summary']['intake_ready']);
        $f->decide($id, $service->show($id)['version'], 'matched', $f->person->institutionalId->value);
        self::assertFalse($service->show($id)['resolution_summary']['intake_ready']);
        self::assertCount(2, $service->show($id)['resolution_summary']['clearances']);
    }

    public function testReviewCannotUseFutureOrPreSourceCompletionDatesOrBackdateAnIssueDecision(): void
    {
        [$f, $id, $service] = $this->context();
        foreach (['2026-08-11', '2026-08-08'] as $date) {
            try {
                $this->save($service, $id, 'source_clearance', $this->input([
                    'c_resolved' => true, 'acted_on' => $date,
                ]));
                self::fail('An invalid actual date was accepted.');
            } catch (\InvalidArgumentException) {
                self::assertSame(2, $service->show($id)['version']);
            }
        }
        $issue = $this->open($service, $id);
        $this->expectException(\InvalidArgumentException::class);
        $this->save($service, $id, 'conflict_decided', $this->input([
            'issue_id' => $issue, 'decision' => 'resolved', 'acted_on' => '2026-08-09',
        ]));
    }

    public function testAcceptedRetrySurvivesExpiryAndNewSourceButRequiresCurrentIndependentDuty(): void
    {
        [$f, $id, $service, $source] = $this->context();
        $input = $this->input(['c_resolved' => true]);
        $reason = 'Fictional reviewed external resolutions.';
        $r = $service->review($id, 2, 'source_clearance', $input, $reason, true);
        $op = new EntityId($r['operation_id']);
        $saved = $service->confirm($id, 2, 'source_clearance', $input, $reason, true, $op, $r['review_token']);
        $f->sis->clock->time = $f->sis->clock->time->modify('+1 day');
        $f->service->receive(array_replace($source, ['number' => 2,
            'transaction_uuid' => 'aaaaaaaa-bbbb-cccc-dddd-000000000002']));
        self::assertSame($saved, $service->confirm(
            $id,
            2,
            'source_clearance',
            $input,
            $reason,
            true,
            $op,
            $r['review_token'],
        ));
        $p = $f->sis->sql->one('sis_access_permissions', ['name' => IsirAuthority::RESOLVE]);
        $f->roles->assign(GrantKind::UserPermission, $f->sis->access->actor, new EntityId($p['id']), false);
        $this->expectException(AccessDeniedException::class);
        $service->confirm($id, 2, 'source_clearance', $input, $reason, true, $op, $r['review_token']);
    }

    public function testStaleReviewsDoNotWriteACompletion(): void
    {
        [$f, $id, $service] = $this->context();
        $input = $this->input(['c_resolved' => true]);
        $reason = 'Fictional stale source review.';
        $r = $service->review($id, 2, 'source_clearance', $input, $reason, true);
        $this->open($service, $id);
        $this->expectException(ConcurrentModificationException::class);
        $service->confirm(
            $id,
            2,
            'source_clearance',
            $input,
            $reason,
            true,
            new EntityId($r['operation_id']),
            $r['review_token']
        );
    }

    public function testRequiredAuditFailureOrIdentityChangeRollsBackTheWholeDecision(): void
    {
        foreach (['failure', 'identity'] as $change) {
            [$f, $id, $service] = $this->context();
            $input = $this->input(['c_resolved' => true]);
            $reason = 'Fictional final source-review fence.';
            $r = $service->review($id, 2, 'source_clearance', $input, $reason, true);
            $audit = new class ($f, $change) implements AuditTrail {
                public function __construct(private IsirFixture $f, private string $change)
                {
                }
                public function record(EntityId $actor, string $action, EntityId $subject): void
                {
                    $this->f->sis->audit->record($actor, $action, $subject);
                    if ($action !== 'isir.resolution_recorded') {
                        return;
                    }
                    if ($this->change === 'failure') {
                        throw new \RuntimeException('Fictional audit failure.');
                    }
                    $this->f->sis->sql->update(
                        'sis_persons',
                        ['family_name' => 'Changed'],
                        ['id' => $this->f->person->id->value],
                    );
                }
                public function forSubject(EntityId $subject): array
                {
                    return $this->f->sis->audit->forSubject($subject);
                }
            };
            try {
                $f->verification($audit)->confirm(
                    $id,
                    2,
                    'source_clearance',
                    $input,
                    $reason,
                    true,
                    new EntityId($r['operation_id']),
                    $r['review_token']
                );
                self::fail('Final review fence did not run.');
            } catch (\RuntimeException) {
                self::assertSame(2, $service->show($id)['version']);
                self::assertSame([], $service->show($id)['resolution_summary']['clearances']);
            }
        }
    }

    public function testChangedReferenceCannotReuseAReviewAndYearsCannotBorrowIssues(): void
    {
        [$f, $id, $service, $source] = $this->context();
        $input = $this->input(['c_resolved' => true]);
        $reason = 'Fictional reviewed external resolutions.';
        $r = $service->review($id, 2, 'source_clearance', $input, $reason, true);
        try {
            $service->confirm(
                $id,
                2,
                'source_clearance',
                array_replace($input, ['reference' => 'FICTIONAL.CHANGED']),
                $reason,
                true,
                new EntityId($r['operation_id']),
                $r['review_token']
            );
            self::fail('An edited source reference reused its proof.');
        } catch (\Domain\Shared\Exception\ValidationException) {
            self::assertSame(2, $service->show($id)['version']);
        }
        $issue = $this->open($service, $id);
        $other = array_replace($source, ['year' => 2027]);
        $otherId = IsirSchema::id($other);
        $f->service->receive($other);
        $f->decide($otherId, 1, 'matched', $f->person->institutionalId->value);
        try {
            $this->save($service, $otherId, 'source_clearance', $this->input(['c_resolved' => true]));
            self::fail('A known prior-year conflict was ignored.');
        } catch (\InvalidArgumentException) {
            self::assertContains('cross_year_conflicts', $service->show($otherId)['resolution_summary']['blockers']);
        }
        self::assertContains('conflicts', $service->show($id)['resolution_summary']['blockers']);
        $this->expectException(\Domain\Shared\Exception\RecordNotFoundException::class);
        $this->decide($service, $otherId, $issue, 'resolved');
    }

    public function testVerificationChangesInvalidateSourceReviewAndDroppingSelectionDoesNotEraseReporting(): void
    {
        [$f, $id, $service, $source] = $this->context(true, ['verification' => 'V4']);
        $result = ['reviewed_on' => '2026-08-10', 'reference' => 'FICTIONAL.IDENTITY',
            'financial_complete' => false, 'identity_code' => 1, 'aware_on' => null, 'existing_evidence' => true];
        $this->save($service, $id, 'verification_result', $result);
        $this->save($service, $id, 'source_clearance', $this->input(['c_resolved' => true]));
        self::assertTrue($service->show($id)['resolution_summary']['intake_ready']);
        $this->save($service, $id, 'verification_result', $result);
        self::assertNull($service->show($id)['resolution_summary']['current_clearance']);
        self::assertCount(1, $service->show($id)['resolution_summary']['clearances']);
        $this->save($service, $id, 'verification_request', ['request_id' => null,
            'requested_on' => '2026-08-01', 'reference' => 'FICTIONAL.ACTUAL.REQUEST', 'identity_requested' => true]);
        $f->service->receive(array_replace($source, ['number' => 2, 'verification' => '', 'c_flag' => false,
            'transaction_uuid' => 'aaaaaaaa-bbbb-cccc-dddd-000000000002']));
        self::assertContains('identity_reporting', $service->show($id)['resolution_summary']['blockers']);
        self::assertFalse($service->show($id)['resolution_summary']['intake_ready']);
    }
}
