<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Tests\Support\SapAppealFixture;

final class SapAppealTest extends TestCase
{
    private function fixture(bool $timeframeFailure = false): SapAppealFixture
    {
        require_once dirname(__DIR__) . '/Support/SapAppealFixture.php';
        return new SapAppealFixture($timeframeFailure);
    }

    public function testActualOwnerAppealAndReviewedOnePeriodProbationDoNotPostMoney(): void
    {
        $f = $this->fixture();
        $s = $f->outcomes->sap->aid->g->sis;
        $money = [$s->sql->rows('sis_journals'), $s->sql->rows('sis_student_accounts')];
        $f->submit();
        self::assertSame('pending', $f->show('owner')['summary']['appeal']['status']);
        $f->save($f->review());
        $r = $f->show();
        self::assertSame('probation', $r['summary']['outcome']);
        self::assertSame('approved', $r['summary']['appeal']['status']);
        self::assertSame($money, [$s->sql->rows('sis_journals'), $s->sql->rows('sis_student_accounts')]);
    }

    public function testPlanRequiresActualOwnerAgreementAndIsMonitoredBeforeCoveringAnotherPeriod(): void
    {
        $f = $this->fixture();
        $f->submit();
        $f->save($f->review(true));
        self::assertSame('plan_pending', $f->show()['summary']['outcome']);
        $f->agree();
        self::assertSame('probation', $f->show('owner')['summary']['outcome']);
        $f->outcomes->sap->aid->asStaff();
        $f->outcomes->advanceAssessment(policyVersion: 3);
        $f->save($f->monitor());
        $r = $f->show();
        self::assertSame('plan', $r['summary']['outcome']);
        self::assertSame('2027-08-20', $r['summary']['plan']['finish_on']);
    }

    public function testDeniedWithdrawnAndDeclinedAppealsRetainActualSubmissionsWithoutRestoringSap(): void
    {
        foreach (['deny', 'withdraw', 'decline'] as $action) {
            $f = $this->fixture();
            $f->submit();
            if ($action === 'withdraw') {
                $r = $f->show('owner');
                $f->save(['kind' => 'appeal_withdrawn', 'appeal_id' => $r['summary']['appeal']['id'],
                    'notice_id' => $r['summary']['notice_id']], 'owner');
            } elseif ($action === 'deny') {
                $f->save($f->review(approved: false));
            } else {
                $f->save($f->review(true));
                $f->agree(false);
            }
            $f->outcomes->sap->aid->asStaff();
            $r = $f->show();
            self::assertSame('ineligible', $r['summary']['outcome']);
            self::assertSame(
                ['deny' => 'denied',
                'withdraw' => 'withdrawn',
                'decline' => 'declined'][$action],
                $r['summary']['appeal']['status']
            );
            self::assertStringContainsString('PRIVATE.STATEMENT', $r['state']['appeal']['request']['why_failed']);
        }
    }

    public function testNoticeAcknowledgmentIsNotAcademicPlanAgreement(): void
    {
        $f = $this->fixture();
        $f->submit();
        $f->save($f->review(true));
        $f->outcomes->sap->aid->asOwner();
        $r = $f->show('owner');
        $f->save(['kind' => 'acknowledgment', 'notice_id' => $r['summary']['notice_id']], 'owner');
        self::assertSame('plan_pending', $f->show('owner')['summary']['outcome']);
        self::assertArrayNotHasKey('plan', $f->show('owner')['summary']);
        $f->agree();
        self::assertSame('active', $f->show('owner')['summary']['plan']['status']);
    }

    public function testProbationDoesNotPermitASecondWarningOrAutomaticContinuation(): void
    {
        $f = $this->fixture();
        $f->submit();
        $f->save($f->review());
        $f->outcomes->advanceAssessment(policyVersion: 3);
        $d = $f->outcomes->decision(true);
        $d['prior_status'] = $d['prior_reference'] = null;
        $d['occurred_on'] = '2027-05-21';
        try {
            $f->save($d);
            self::fail('Probation became another warning.');
        } catch (\InvalidArgumentException) {
            self::assertSame('probation', $f->show()['summary']['outcome']);
        }
        $d['warning'] = false;
        $f->save($d);
        self::assertSame('ineligible', $f->show()['summary']['outcome']);
    }

    public function testPlanFailureAndFiniteDeadlineCannotBeOverriddenByStaffAttestation(): void
    {
        foreach (['requirements', 'deadline'] as $failure) {
            $f = $this->fixture();
            $f->submit();
            $review = $f->review(true);
            if ($failure === 'deadline') {
                $review['plan']['finish_on'] = '2027-05-20';
            }
            $f->save($review);
            $f->agree();
            $f->outcomes->sap->aid->asStaff();
            $f->outcomes->advanceAssessment(policyVersion: 3);
            $f->save($f->monitor($failure !== 'requirements'));
            self::assertSame('ineligible', $f->show()['summary']['outcome']);
            self::assertSame('failed', $f->show()['summary']['plan']['status']);
        }
    }

    public function testSuccessfulProgramCompletionCanCloseAnAgreedPlanWithoutInventingAnotherPeriod(): void
    {
        $f = $this->fixture();
        $f->submit();
        $review = $f->review(true);
        $review['plan']['finish_kind'] = 'program_completion';
        $f->save($review);
        $f->agree();
        $f->outcomes->sap->aid->asStaff();
        $f->outcomes->advanceAssessment(policyVersion: 3);
        $f->save($f->monitor());
        $s = $f->outcomes->sap->aid->g->sis;
        $s->clock->time = new \DateTimeImmutable('2027-08-21T12:00:00Z');
        $m = $f->outcomes->sap->assessment();
        $m['policy_version'] = 3;
        $m['term_id'] = $f->show()['summary']['period']['id'];
        $m['evaluated_on'] = '2027-08-21';
        $m['remaining_milli'] = 0;
        $m['gpa_milli'] = 1900;
        $f->outcomes->assessment = new \Domain\Shared\ValueObject\EntityId($f->outcomes->sap->save(
            null,
            0,
            $f->outcomes->sap->aid->student,
            $m
        )['id']);
        $f->save($f->monitor(complete: true));
        $r = $f->show();
        self::assertSame('plan_completed', $r['summary']['outcome']);
        self::assertSame('FICT.SUMMER', $r['summary']['period']['code']);
        self::assertSame('completed', $r['summary']['plan']['status']);
    }

    public function testAmendmentDenialKeepsOriginalPlanAndOnlyNewOwnerAgreementChangesItsTerms(): void
    {
        $f = $this->fixture();
        $f->submit();
        $f->save($f->review(true));
        $f->agree();
        $original = $f->show('owner')['summary']['plan'];
        $f->submit('plan_change');
        $f->save($f->review(approved: false));
        self::assertSame($original, $f->show()['summary']['plan']);
        $f->outcomes->advanceAssessment(policyVersion: 3);
        $f->save($f->monitor());
        self::assertSame('denied', $f->show()['summary']['appeal']['status']);
        $f->submit('plan_change');
        $review = $f->review(true);
        $review['plan']['finish_on'] = '2027-12-20';
        $f->save($review);
        self::assertSame('2027-08-20', $f->show()['summary']['plan']['finish_on']);
        $f->agree();
        $r = $f->show('owner');
        self::assertSame('2027-12-20', $r['summary']['plan']['finish_on']);
        self::assertSame('plan', $r['summary']['outcome']);
    }

    public function testMaximumTimeframeAppealNeedsAPlanAndFeasibilityCannotBeOmitted(): void
    {
        $f = $this->fixture(true);
        $f->submit();
        $input = $f->review();
        try {
            $f->save($input);
            self::fail('A timeframe failure got unplanned probation.');
        } catch (\InvalidArgumentException) {
            self::assertSame('pending', $f->show()['summary']['appeal']['status']);
        }
        $input = $f->review(true);
        $input['feasible'] = false;
        try {
            $f->save($input);
            self::fail('An infeasible plan was approved.');
        } catch (\InvalidArgumentException) {
            self::assertSame('pending', $f->show()['summary']['appeal']['status']);
        }
        $f->save($f->review(true));
        self::assertSame('offered', $f->show()['summary']['appeal']['status']);
    }

    public function testPrivateAppealDetailsRequireTheirOwnDutyAndOtherOwnersCannotAgree(): void
    {
        $f = $this->fixture();
        $f->submit();
        $f->save($f->review(true));
        self::assertTrue($f->show()['can_review_appeals']);
        $s = $f->outcomes->sap->aid->g->sis;
        $permission = $s->sql->one('sis_access_permissions', ['name' => \Domain\Aid\Service\SapOutcomeService::APPEAL]);
        $f->outcomes->sap->aid->g->roles->assign(
            \Domain\Access\Enum\GrantKind::UserPermission,
            $s->access->actor,
            new \Domain\Shared\ValueObject\EntityId($permission['id']),
            false
        );
        $restricted = $f->show();
        self::assertFalse($restricted['can_review_appeals']);
        self::assertTrue($restricted['can_record_outcomes']);
        $decisionDuty = $s->sql->one('sis_access_permissions', ['name' => 'sis:aid:sap:decide']);
        $f->outcomes->sap->aid->g->roles->assign(
            \Domain\Access\Enum\GrantKind::UserPermission,
            $s->access->actor,
            new \Domain\Shared\ValueObject\EntityId($decisionDuty['id']),
            false
        );
        self::assertFalse($f->show()['can_record_outcomes']);
        $encoded = json_encode($restricted, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('PRIVATE.STATEMENT', $encoded);
        self::assertStringNotContainsString('PRIVATE.CHANGE', $encoded);
        $f->outcomes->sap->aid->asOwner();
        $r = $f->show('owner');
        self::assertArrayNotHasKey('can_review_appeals', $r);
        self::assertArrayNotHasKey('can_record_outcomes', $r);
        $s->access->actor = $s->user();
        $this->expectException(\Domain\Shared\Exception\AccessDeniedException::class);
        $f->outcomes->service->review(
            $f->id,
            $r['version'],
            $f->outcomes->sap->aid->student,
            ['kind' => 'plan_agreed',
                'appeal_id' => $r['summary']['appeal']['id'],
                'notice_id' => $r['summary']['notice_id'],
                'accept' => true],
            'Fictional unauthorized agreement.',
            'owner'
        );
    }

    public function testStaleSourceRejectsApprovalAndReasonedVoidPreservesActualAppealFacts(): void
    {
        $f = $this->fixture();
        $f->submit();
        $input = $f->review();
        $m = $f->outcomes->sap->assessment();
        $m['policy_version'] = 3;
        $m['gpa_milli'] = 2001;
        $f->outcomes->sap->save($f->outcomes->assessment, 2, $f->outcomes->sap->aid->student, $m);
        try {
            $f->save($input);
            self::fail('An obsolete source approved an appeal.');
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertFalse($f->show()['summary']['source_current']);
        }
        $r = $f->show(); $f->save(['kind' => 'appeal_voided', 'appeal_id' => $r['summary']['appeal']['id'],
            'occurred_on' => '2026-12-21',
                'message' => 'Fictional notice: the associated assessment requires correction.']);
        self::assertSame('voided', $f->show()['summary']['appeal']['status']);
        $f->save($f->outcomes->decision());
        self::assertSame('satisfactory', $f->show()['summary']['outcome']);
        self::assertTrue(array_any(
            $f->show()['history'],
            static fn(array $h): bool => $h['definition']['kind'] === 'appeal_submitted'
        ));
    }

    public function testExpiredReviewsAndFinalAuditFailureCannotPublishAPlanOrFakeOwnerAgreement(): void
    {
        foreach (['expiry', 'audit', 'authority'] as $failure) {
            $f = $this->fixture();
            $f->submit();
            $input = $f->review(true);
            $g = $f->outcomes->sap->aid->g;
            $s = $g->sis;
            if ($failure !== 'expiry') {
                $audit = new class ($s, $failure) implements \Domain\Audit\Repository\AuditTrail {
                    public function __construct(private \SisFixture $s, private string $failure)
                    {
                    }
                    public function forSubject(\Domain\Shared\ValueObject\EntityId $subject): array
                    {
                        return [];
                    }
                    public function record(
                        \Domain\Shared\ValueObject\EntityId $actor,
                        string $action,
                        \Domain\Shared\ValueObject\EntityId $subject
                    ): void {
                        if ($action !== 'sap_outcome.recorded') {
                            return;
                        }
                        if ($this->failure === 'audit') {
                            throw new \RuntimeException('Fictional required appeal audit failure.');
                        }
                        $this->s->sql->execute(
                            'DELETE FROM sis_access_user_permissions WHERE user_id = ?',
                            [$actor->value]
                        );
                    }
                };
                $f->outcomes->service = $f->outcomes->make($audit);
            }
            $r = $f->outcomes->service->review(
                $f->id,
                2,
                $f->outcomes->sap->aid->student,
                $input,
                'Fictional pending plan review.'
            );
            $before = $s->sql->rows('sis_history_events');
            if ($failure === 'expiry') {
                $s->clock->time = $s->clock->time->modify('+20 minutes');
            }
            try {
                $f->outcomes->service->confirm(
                    $f->id,
                    2,
                    $f->outcomes->sap->aid->student,
                    $input,
                    'Fictional pending plan review.',
                    new \Domain\Shared\ValueObject\EntityId($r['operation_id']),
                    $r['review_token']
                );
                self::fail('A failed final review published a plan.');
            } catch (
                \RuntimeException |
                \Domain\Shared\Exception\AccessDeniedException |
                \Domain\Shared\Exception\ConcurrentModificationException
            ) {
                self::assertSame($before, $s->sql->rows('sis_history_events'));
                self::assertSame('pending', $f->show()['summary']['appeal']['status']);
                self::assertArrayNotHasKey('plan', $f->show()['summary']);
            }
        }
    }

    public function testAcceptedApprovalRetryAfterOwnerAgreementReturnsOriginalReceiptWithoutReplacingThePlan(): void
    {
        $f = $this->fixture();
        $f->submit();
        $input = $f->review(true);
        $svc = $f->outcomes->service;
        $r = $svc->review($f->id, 2, $f->outcomes->sap->aid->student, $input, 'Fictional reviewed offer.');
        $confirm = fn() => $svc->confirm(
            $f->id,
            2,
            $f->outcomes->sap->aid->student,
            $input,
            'Fictional reviewed offer.',
            new \Domain\Shared\ValueObject\EntityId($r['operation_id']),
            $r['review_token']
        );
        $receipt = $confirm();
        $f->agree();
        $f->outcomes->sap->aid->asStaff();
        $f->outcomes->sap->aid->g->sis->clock->time = $f->outcomes->sap->aid->g->sis->clock->time->modify('+2 hours');
        self::assertSame($receipt, $confirm());
        self::assertSame('probation', $f->show()['summary']['outcome']);
        self::assertSame(4, $f->show()['summary']['plan']['accepted_version']);
    }

    public function testCasesWithNoAppealFactsRetainTheirOriginalProtectedStateShape(): void
    {
        require_once dirname(__DIR__) . '/Support/SapOutcomeFixture.php';
        $f = new \Tests\Support\SapOutcomeFixture();
        $id = new \Domain\Shared\ValueObject\EntityId($f->save(null, 0, $f->decision())['id']);
        $r = $f->service->show($id);
        $d = $r['history'][0]['definition'];
        $old = ['decision' => $d, 'decision_version' => 1, 'voided' => false, 'warning_period' => null,
            'deliveries' => [], 'acknowledgments' => []];
        self::assertSame(
            \Domain\Finance\ValueObject\LedgerSchema::hash($old),
            \Domain\Finance\ValueObject\LedgerSchema::hash($r['state'])
        );
        self::assertArrayNotHasKey('appeal', $r['state']);
        self::assertArrayNotHasKey('plan', $r['state']);
    }

    public function testPublishedDisabledAppealsAndActualDeadlineAreEnforced(): void
    {
        foreach (['disabled', 'deadline'] as $case) {
            $f = $this->fixture();
            $sap = $f->outcomes->sap;
            $sap->input['outcomes']['appeals'] = ['enabled' => $case !== 'disabled',
                'allow_plans' => true,
                'deadline_days' => 1];
            $sap->save($sap->policy, 3, null, $sap->input);
            $m = $sap->assessment();
            $m['policy_version'] = 4;
            $m['gpa_milli'] = 1900;
            $sap->save($f->outcomes->assessment, 2, $sap->aid->student, $m);
            $f->save($f->outcomes->decision());
            if ($case === 'deadline') {
                $sap->aid->g->sis->clock->time = $sap->aid->g->sis->clock->time->modify('+2 days');
            }
            try {
                $f->submit();
                self::fail('An unavailable appeal was submitted.');
            } catch (\InvalidArgumentException) {
                self::assertArrayNotHasKey('appeal', $f->show('owner')['summary']);
            }
        }
    }

    public function testAnOldAgreementReviewCannotAcceptAVoidedPlanOffer(): void
    {
        $f = $this->fixture();
        $f->submit();
        $f->save($f->review(true));
        $f->outcomes->sap->aid->asOwner();
        $r = $f->show('owner');
        $input = ['kind' => 'plan_agreed',
            'appeal_id' => $r['summary']['appeal']['id'],
            'notice_id' => $r['summary']['notice_id'],
            'accept' => true];
        $review = $f->outcomes->service->review(
            $f->id,
            3,
            $f->outcomes->sap->aid->student,
            $input,
            'Fictional reviewed owner agreement.',
            'owner'
        );
        $f->outcomes->sap->aid->asStaff();
        $f->save(['kind' => 'appeal_voided',
            'appeal_id' => $r['summary']['appeal']['id'],
            'occurred_on' => '2026-12-21',
            'message' => 'Fictional notice: the proposed terms were entered in error.']);
        $f->outcomes->sap->aid->asOwner();
        try {
            $f->outcomes->service->confirm(
                $f->id,
                3,
                $f->outcomes->sap->aid->student,
                $input,
                'Fictional reviewed owner agreement.',
                new \Domain\Shared\ValueObject\EntityId($review['operation_id']),
                $review['review_token'],
                'owner'
            );
            self::fail('A stale offer received consent.');
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame('ineligible', $f->show('owner')['summary']['outcome']);
            self::assertArrayNotHasKey('plan', $f->show('owner')['summary']);
        }
    }

    public function testOwnerCanDeclineAnOfferAfterSourceCorrectionOrPeriodEndWithoutActivatingIt(): void
    {
        foreach (['source', 'period'] as $change) {
            $f = $this->fixture();
            $f->submit();
            $f->save($f->review(true));
            $sap = $f->outcomes->sap;
            if ($change === 'source') {
                $m = $sap->assessment();
                $m['policy_version'] = 3;
                $m['gpa_milli'] = 2001;
                $sap->save($f->outcomes->assessment, 2, $sap->aid->student, $m);
            } else {
                $sap->aid->g->sis->clock->time = new \DateTimeImmutable('2027-05-21T12:00:00Z');
            }
            $f->agree(false);
            $r = $f->show('owner');
            self::assertSame('declined', $r['summary']['appeal']['status']);
            self::assertSame('ineligible', $r['summary']['outcome']);
            self::assertArrayNotHasKey('plan', $r['summary']);
        }
    }

    public function testPlanCorrectionPreservesOriginalAgreementAndCanVoidItAfterAnAmendmentDenial(): void
    {
        foreach (['amendment', 'original'] as $target) {
            $f = $this->fixture();
            $f->submit();
            $f->save($f->review(true));
            $f->agree();
            $original = $f->show('owner')['summary']['plan'];
            $f->submit('plan_change');
            $review = $f->review(true, $target === 'amendment');
            if ($target === 'amendment') {
                $review['plan']['finish_on'] = '2027-12-20';
            }
            $f->save($review);
            if ($target === 'amendment') {
                $f->agree();
                $f->outcomes->sap->aid->asStaff();
            }
            $r = $f->show();
            $f->save([
                'kind' => 'appeal_voided',
                'appeal_id' => $target === 'amendment' ? $r['summary']['appeal']['id'] : $original['id'],
                'occurred_on' => '2026-12-21',
                'message' => 'Fictional notice: the identified plan entry was recorded in error.',
            ]);
            $r = $f->show();
            if ($target === 'amendment') {
                self::assertSame($original, $r['summary']['plan']);
                self::assertSame('voided', $r['summary']['appeal']['status']);
            } else {
                self::assertSame('voided', $r['summary']['plan']['status']);
                self::assertSame('denied', $r['summary']['appeal']['status']);
                self::assertSame('ineligible', $r['summary']['outcome']);
            }
            self::assertTrue(array_any(
                $r['history'],
                static fn(array $h): bool => $h['definition']['kind'] === 'plan_agreed'
            ));
        }
    }
}
