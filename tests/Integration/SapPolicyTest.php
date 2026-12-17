<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Finance\ValueObject\LedgerSchema;
use PHPUnit\Framework\TestCase;
use Tests\Support\SapPolicyFixture;

final class SapPolicyTest extends TestCase
{
    private function fixture(): SapPolicyFixture
    {
        require_once dirname(__DIR__) . '/Support/SapPolicyFixture.php';
        return new SapPolicyFixture();
    }

    public function testPublishedProgramScheduleSelectsAnExactPolicyAndRetainsTheCreditBandAndSelection(): void
    {
        $f = $this->fixture();
        $s = $f->sap->aid->g->sis;
        $money = [$s->sql->rows('sis_journals'), $s->sql->rows('sis_student_accounts')];
        $r = $f->match();
        self::assertSame(2, $r['policy']['version']);
        self::assertSame($f->schedule->value, $r['schedule']['id']);
        $id = new EntityId($f->sap->save(null, 0, $f->sap->aid->student, $f->assessment())['id']);
        $d = $f->sap->service->show($id)['definition'];
        self::assertSame(30000, $d['result']['progression']['from_milli']);
        self::assertSame(2000, $d['result']['progression']['minimum_gpa_milli']);
        self::assertSame('standards_met', $d['result']['status']);
        self::assertSame($money, [$s->sql->rows('sis_journals'), $s->sql->rows('sis_student_accounts')]);
        $f->sap->aid->asOwner();
        $owner = $f->sap->service->show($id, 'owner');
        self::assertSame('2026-12-21', $owner['current']['selection']['checked_on']);
        $json = json_encode($owner, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('event_id', $json);
        self::assertStringNotContainsString('PRIVATE', $json);
        self::assertStringNotContainsString('schedule', $json);
    }

    public function testAProgressionBoundaryChangesTheActualGpaAndPaceChecksWithoutChangingHistory(): void
    {
        $f = $this->fixture();
        $m = $f->assessment();
        $m['attempted_milli'] = 29999;
        $m['gpa_milli'] = 1750;
        $id = new EntityId($f->sap->save(null, 0, $f->sap->aid->student, $m)['id']);
        self::assertSame('standards_met', $f->sap->service->show($id)['definition']['result']['status']);
        $m['attempted_milli'] = 30000;
        $f->sap->save($id, 1, $f->sap->aid->student, $m);
        $r = $f->sap->service->show($id);
        self::assertSame('standards_not_met', $r['definition']['result']['status']);
        self::assertSame('standards_met', $r['history'][0]['definition']['result']['status']);
        self::assertSame(2000, $r['definition']['result']['progression']['minimum_gpa_milli']);
    }

    public function testARepublishedPolicyDoesNotSilentlyMoveThePublishedScheduleOrEarlierAssessment(): void
    {
        $f = $this->fixture();
        $m = $f->assessment();
        $id = new EntityId($f->sap->save(null, 0, $f->sap->aid->student, $m)['id']);
        $before = $f->sap->service->show($id)['definition'];
        $f->sap->input['progression']['bands'][0]['minimum_gpa_milli'] = 3500;
        $f->sap->save($f->sap->policy, 2, null, $f->sap->input);
        self::assertSame(2, $f->match()['policy']['version']);
        self::assertSame(LedgerSchema::hash($before), LedgerSchema::hash($f->sap->service->show($id)['definition']));
        $m['selection_mode'] = 'retained';
        $m['selection_hash'] = null;
        $m['gpa_milli'] = 2100;
        $f->sap->save($id, 1, $f->sap->aid->student, $m);
        $r = $f->sap->service->show($id);
        self::assertSame(2, $r['definition']['policy']['version']);
        self::assertSame(2000, $r['definition']['result']['progression']['minimum_gpa_milli']);
        self::assertSame($before['selection'], $r['definition']['selection']);
    }

    public function testSavedPolicyAndScheduleReceiptsVerifyTheOriginalAndLaterPublications(): void
    {
        $fixture = $this->fixture();
        $sis = $fixture->sap->aid->g->sis;
        $service = $fixture->sap->service;
        $policy = $fixture->sap->policy;
        $schedule = $fixture->schedule;
        $originalPolicy = $service->show($policy)['history'][0];
        $originalSchedule = $service->show($schedule)['history'][0];
        $fixture->sap->save($schedule, 1, null, array_replace($fixture->scheduleInput, ['active' => false]));
        foreach ([[$policy, $originalPolicy], [$schedule, $originalSchedule]] as [$id, $original]) {
            $reference = new EntityId($original['operation_id']);
            $receipt = $service->publicationReceipt($id, $reference);
            self::assertSame($original['definition'], $receipt['definition']);
            self::assertSame(1, $receipt['version']);
            self::assertSame(2, $receipt['current']['version']);
            self::assertArrayNotHasKey('reason', $receipt);
            $audit = $this->createMock(AuditTrail::class);
            $audit->expects(self::once())->method('record')->with($sis->access->actor, 'sap_assessment.publication_receipt_read', $id)
                ->willReturnCallback(static function () use ($sis, $reference): void {
                    $sis->sql->update(
                        'sis_history_operations',
                        ['sealed_receipt' => 'fictional invalid SAP publication receipt'],
                        ['id' => $reference->value],
                    );
                });
            try {
                $fixture->sap->make($audit)->publicationReceipt($id, $reference);
                self::fail('Lookup returned the SAP publication after its protected evidence changed.');
            } catch (CorruptHistoryException) {
                self::assertSame($receipt, $service->publicationReceipt($id, $reference));
            }
        }
    }

    public function testInclusiveScheduleBoundariesMatchExactlyOnePeriodAndOverlapsAreRefused(): void
    {
        $f = $this->fixture();
        $input = $f->scheduleInput;
        $input['entries'][0]['through'] = '2026-12-20';
        $input['entries'][] = array_replace($input['entries'][0], ['from' => '2026-12-20', 'through' => null]);
        try {
            $f->sap->save($f->schedule, 1, null, $input);
            self::fail('Inclusive schedule periods overlapped.');
        } catch (\InvalidArgumentException) {
            self::assertSame(1, $f->sap->service->schedule(new EntityId($input['program_id']))['version']);
        }
        $input['entries'][1]['from'] = '2026-12-21';
        $f->sap->save($f->schedule, 1, null, $input);
        self::assertSame('2026-12-20', $f->match()['window']['through']);
        $s = $f->sap->aid->g->sis;
        $s->sql->update('sis_terms', ['ends_on' => '2026-12-21'], ['id' => $s->term->value]);
        self::assertSame('2026-12-21', $f->match()['window']['from']);
    }

    public function testRetirementAndGapsStopFreshMatchesWhileAnEarlierSelectionCanBeRetained(): void
    {
        foreach (['schedule', 'policy', 'gap'] as $change) {
            $f = $this->fixture();
            $m = $f->assessment();
            $id = new EntityId($f->sap->save(null, 0, $f->sap->aid->student, $m)['id']);
            if ($change === 'policy') {
                $f->sap->input['active'] = false;
                $f->sap->save($f->sap->policy, 2, null, $f->sap->input);
            } else {
                $input = $f->scheduleInput;
                if ($change === 'schedule') {
                    $input['active'] = false;
                } else {
                    $input['entries'][0]['through'] = '2026-06-01';
                }
                $f->sap->save($f->schedule, 1, null, $input);
            }
            try {
                $f->match();
                self::fail('An unavailable schedule or policy matched.');
            } catch (\InvalidArgumentException) {
                $m['selection_mode'] = 'retained';
                $m['selection_hash'] = null;
                $m['gpa_milli'] = 2100;
                $f->sap->save($id, 1, $f->sap->aid->student, $m);
                self::assertSame(1, $f->sap->service->show($id)['definition']['selection']['schedule']['version']);
            }
        }
    }

    public function testChangedScheduleInvalidatesThePendingAutomaticAssessmentWithoutInventingHistory(): void
    {
        $f = $this->fixture();
        $m = $f->assessment();
        $r = $f->sap->service->review(null, 0, $f->sap->aid->student, $m, 'Fictional reviewed program selection.');
        $input = $f->scheduleInput;
        $input['name'] = 'Fictional revised schedule';
        $f->sap->save($f->schedule, 1, null, $input);
        try {
            $f->sap->service->confirm(
                new EntityId($r['proposal']['id']),
                0,
                $f->sap->aid->student,
                $m,
                'Fictional reviewed program selection.',
                new EntityId($r['operation_id']),
                $r['review_token']
            );
            self::fail('A changed program schedule accepted an obsolete match.');
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertNull($f->sap->ledger->load(new EntityId($r['proposal']['id'])));
        }
        $m = $f->assessment();
        $id = new EntityId($f->sap->save(null, 0, $f->sap->aid->student, $m)['id']);
        self::assertSame(2, $f->sap->service->show($id)['definition']['selection']['schedule']['version']);
    }

    public function testMissingOrCorruptScheduleHeadersCannotFallBackToScanningPolicyHeaders(): void
    {
        foreach (['missing', 'corrupt'] as $damage) {
            $f = $this->fixture();
            $s = $f->sap->aid->g->sis;
            if ($damage === 'missing') {
                $s->sql->execute('DELETE FROM sis_sap_assessments WHERE id = ?', [$f->schedule->value]);
            } else {
                $s->sql->update(
                    'sis_sap_assessments',
                    ['source_hash' => str_repeat('a', 64)],
                    ['id' => $f->schedule->value]
                );
            }
            try {
                $f->match();
                self::fail('An unverified program schedule selected a policy.');
            } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
                self::assertNotEmpty($s->sql->rows('sis_history_events'));
            }
        }
    }

    public function testActualDutiesProtectMatchingAndPublishing(): void
    {
        $f = $this->fixture();
        $s = $f->sap->aid->g->sis;
        $permission = $s->sql->one(
            'sis_access_permissions',
            ['name' => \Domain\Aid\Service\SapAssessmentService::EVALUATE]
        );
        $f->sap->aid->g->roles->assign(
            \Domain\Access\Enum\GrantKind::UserPermission,
            $s->access->actor,
            new EntityId($permission['id']),
            false
        );
        try {
            $f->match();
            self::fail('Matching ignored an evaluation-duty revocation.');
        } catch (\Domain\Shared\Exception\AccessDeniedException) {
            self::assertTrue(true);
        }
        $permission = $s->sql->one(
            'sis_access_permissions',
            ['name' => \Domain\Aid\Service\SapAssessmentService::MANAGE]
        );
        $f->sap->aid->g->roles->assign(
            \Domain\Access\Enum\GrantKind::UserPermission,
            $s->access->actor,
            new EntityId($permission['id']),
            false
        );
        $program = new EntityId($f->scheduleInput['program_id']);
        $current = $f->sap->service->schedule($program);
        self::assertFalse($current['can_manage_policies']);
        self::assertSame(1, $current['version']);
        $this->expectException(\Domain\Shared\Exception\AccessDeniedException::class);
        $f->sap->save($f->schedule, 1, null, $f->scheduleInput);
    }

    public function testVoidsAndAcceptedOriginalRetriesKeepTheActualOriginalSelection(): void
    {
        $f = $this->fixture();
        $m = $f->assessment();
        $student = $f->sap->aid->student;
        $r = $f->sap->service->review(null, 0, $student, $m, 'Fictional original selected assessment.');
        $args = [new EntityId($r['proposal']['id']), 0, $student, $m, 'Fictional original selected assessment.',
            new EntityId($r['operation_id']), $r['review_token']];
        $receipt = $f->sap->service->confirm(...$args);
        $before = $f->sap->service->show($args[0])['definition']['selection'];
        $retire = $f->scheduleInput;
        $retire['active'] = false;
        $f->sap->save($f->schedule, 1, null, $retire);
        $f->sap->aid->g->sis->clock->time = $f->sap->aid->g->sis->clock->time->modify('+1 day');
        self::assertSame($receipt, $f->sap->service->confirm(...$args));
        $m['selection_mode'] = 'retained';
        $m['selection_hash'] = null;
        $m['voided'] = true;
        $f->sap->save($args[0], 1, $student, $m);
        $d = $f->sap->service->show($args[0])['definition'];
        self::assertSame($before, $d['selection']);
        self::assertSame('voided', $d['result']['status']);
    }

    public function testRequiredFinalAuditSourceChangeAuthorityLossAndExpiryRollBackAutomaticAcceptance(): void
    {
        foreach (['audit', 'schedule', 'authority', 'expiry'] as $failure) {
            $f = $this->fixture();
            $m = $f->assessment();
            $s = $f->sap->aid->g->sis;
            $audit = new class ($f, $failure) implements \Domain\Audit\Repository\AuditTrail {
                public function __construct(private SapPolicyFixture $fixture, private string $failure)
                {
                }
                public function forSubject(EntityId $subject): array
                {
                    return [];
                }
                public function record(EntityId $actor, string $action, EntityId $subject): void
                {
                    if ($action !== 'sap_assessment.recorded') {
                        return;
                    }
                    $f = $this->fixture;
                    $s = $f->sap->aid->g->sis;
                    if ($this->failure === 'audit') {
                        throw new \RuntimeException('Fictional required policy audit failure.');
                    }
                    if ($this->failure === 'schedule') {
                        $input = $f->scheduleInput;
                        $input['name'] = 'Fictional intervening schedule';
                        $f->sap->save($f->schedule, 1, null, $input);
                    } elseif ($this->failure === 'authority') {
                        $s->sql->execute('DELETE FROM sis_access_user_permissions WHERE user_id = ?', [$actor->value]);
                    } else {
                        $s->clock->time = $s->clock->time->modify('+21 minutes');
                    }
                }
            };
            $service = $f->sap->make($audit);
            $r = $service->review(null, 0, $f->sap->aid->student, $m, 'Fictional program-policy acceptance.');
            $before = $s->sql->rows('sis_history_events');
            try {
                $service->confirm(
                    new EntityId($r['proposal']['id']),
                    0,
                    $f->sap->aid->student,
                    $m,
                    'Fictional program-policy acceptance.',
                    new EntityId($r['operation_id']),
                    $r['review_token']
                );
                self::fail('An invalid final policy boundary committed.');
            } catch (
                \RuntimeException | \Domain\Shared\Exception\AccessDeniedException |
                \Domain\Shared\Exception\ConcurrentModificationException
            ) {
                self::assertSame($before, $s->sql->rows('sis_history_events'));
                self::assertNull($f->sap->ledger->load(new EntityId($r['proposal']['id'])));
            }
        }
    }
    public function testProgressionFailureFlowsIntoTheActualWarningAndStudentNoticeWorkflow(): void
    {
        require_once dirname(__DIR__) . '/Support/SapOutcomeFixture.php';
        $f = new \Tests\Support\SapOutcomeFixture();
        $input = $f->sap->input;
        $input['minimum_gpa_milli'] = 1500;
        $input['progression'] = ['basis' => 'attempted_milli', 'bands' => [
            ['from_milli' => 30000, 'minimum_gpa_milli' => 2500, 'pace_numerator' => 2, 'pace_denominator' => 3],
        ]];
        $f->sap->save($f->sap->policy, 2, null, $input);
        $m = $f->sap->assessment();
        $m['policy_version'] = 3;
        $f->sap->save($f->assessment, 1, $f->sap->aid->student, $m);
        $assessment = $f->sap->service->show($f->assessment)['definition'];
        self::assertFalse($assessment['result']['gpa_met']);
        self::assertSame(2500, $assessment['result']['progression']['minimum_gpa_milli']);
        $id = new EntityId($f->save(null, 0, $f->decision(true))['id']);
        $outcome = $f->service->show($id);
        self::assertSame('warning', $outcome['summary']['outcome']);
        self::assertTrue($outcome['summary']['notice_pending']);
        self::assertNotEmpty($outcome['summary']['notice_id']);
    }
    public function testScheduledOlderPublicationCanCalculateActualCourseworkAndRetainItsProgressionResult(): void
    {
        require_once dirname(__DIR__) . '/Support/SapCourseworkFixture.php';
        $f = new \Tests\Support\SapCourseworkFixture();
        $s = $f->sap->aid->g->sis;
        $p = $f->sap->input;
        $p['progression'] = ['basis' => 'completed_milli', 'bands' => [
            ['from_milli' => 3000, 'minimum_gpa_milli' => 2500, 'pace_numerator' => 2, 'pace_denominator' => 3],
        ]];
        $f->sap->save($f->sap->policy, 2, null, $p);
        $f->sap->save(null, 0, null, ['record_kind' => 'schedule', 'name' => 'Fictional coursework policy schedule',
            'program_id' => $p['program_id'], 'active' => true, 'entries' => [[
                'from' => '2026-01-01', 'through' => null, 'policy_id' => $f->sap->policy->value, 'policy_version' => 3,
            ]]]);
        $p['progression']['bands'][0]['minimum_gpa_milli'] = 4500;
        $f->sap->save($f->sap->policy, 3, null, $p);
        $match = $f->sap->service->policyMatch($f->sap->aid->student, $f->sap->pursuit, $s->term);
        $context = array_replace($f->context(), ['policy_version' => 3, 'selection_mode' => 'automatic',
            'selection_hash' => $match['selection_hash']]);
        $e = $f->sap->service->courseworkPreview($f->sap->aid->student, $context);
        $m = array_replace(
            $f->sap->assessment(),
            $context,
            array_intersect_key($e['totals'], array_flip(['attempted_milli', 'completed_milli', 'gpa_milli'])),
            ['coursework_hash' => $e['source_hash'], 'source_qualified' => true]
        );
        $id = new EntityId($f->sap->save(null, 0, $f->sap->aid->student, $m)['id']);
        $r = $f->sap->service->show($id)['definition'];
        self::assertSame(3, $r['policy']['version']);
        self::assertSame(3000, $r['result']['progression']['credits_milli']);
        self::assertSame(2500, $r['result']['progression']['minimum_gpa_milli']);
        self::assertSame('standards_met', $r['result']['status']);
        self::assertSame($e['source_hash'], $r['coursework']['source_hash']);
    }
}
