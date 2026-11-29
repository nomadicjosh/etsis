<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\ValueObject\IsirSchema;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\IsirFixture;

final class IsirVerificationTest extends TestCase
{
    private function context(string $group = 'V5'): array
    {
        require_once dirname(__DIR__) . '/Support/IsirFixture.php';
        $f = new IsirFixture();
        $source = $f::source();
        $source['verification'] = $group;
        $id = IsirSchema::id($source);
        $f->service->receive($source);
        $f->decide($id, 1, 'matched', $f->person->institutionalId->value);
        return [$f, $id, $f->verification(), $source];
    }
    private function save($service, EntityId $id, string $action, array $input): array
    {
        $version = $service->show($id)['version'];
        $reason = 'Fictional approved external verification action.';
        $r = $service->review($id, $version, $action, $input, $reason, true);
        return $service->confirm(
            $id,
            $version,
            $action,
            $input,
            $reason,
            true,
            new EntityId($r['operation_id']),
            $r['review_token']
        );
    }
    private function request(): array
    {
        return ['request_id' => null, 'requested_on' => '2026-08-01', 'reference' => 'FICTIONAL.REQUEST',
            'identity_requested' => true];
    }
    private function reviewInput(?int $code = 1, bool $financial = true): array
    {
        return ['reviewed_on' => '2026-08-05', 'reference' => 'FICTIONAL.REVIEW',
            'financial_complete' => $financial, 'identity_code' => $code, 'aware_on' => null,
                'existing_evidence' => false];
    }
    private function report(
        $service,
        EntityId $id,
        string $date = '2026-08-06',
        string $reference = 'FICTIONAL.FPP'
    ): array {
        $r = $service->show($id);
        $identity = $r['summary']['reporting']['latest_identity'];
        return $this->save(
            $service,
            $id,
            'verification_report',
            ['result_id' => $identity['result_id'], 'reported_on' => $date, 'reference' => $reference]
        );
    }

    public function testV5RequestResultAndActualReportingReceiptCompleteVerificationWithoutChangingSourceFlags(): void
    {
        [$f, $id, $service, $source] = $this->context();
        $this->save($service, $id, 'verification_request', $this->request());
        self::assertSame('2026-09-30', $service->show($id)['summary']['reporting']['due_on']);
        $this->save($service, $id, 'verification_result', $this->reviewInput());
        self::assertFalse($service->show($id)['summary']['ready']);
        $this->report($service, $id);
        $r = $service->show($id);
        self::assertTrue($r['summary']['ready']);
        self::assertSame(
            \Domain\Finance\ValueObject\LedgerSchema::hash($source),
            \Domain\Finance\ValueObject\LedgerSchema::hash($r['state']['transactions'][1])
        );
        $f->decide($id, $r['version'], 'reviewed', 'reviewed');
        self::assertSame('reviewed', $f->service->show($id)['state']['disposition']);
        self::assertCount(1, $r['summary']['reports']);
        self::assertSame(60, $r['summary']['requests'][0]['rules']['first_days']);
    }

    public function testV1NeedsFinancialReviewAndV4NeedsIdentityButNoFinancialAttestation(): void
    {
        foreach (['V1', 'V4'] as $group) {
            [$f, $id, $service] = $this->context($group);
            $request = $this->request();
            $request['identity_requested'] = $group !== 'V1';
            $this->save($service, $id, 'verification_request', $request);
            $this->save($service, $id, 'verification_result', $this->reviewInput(
                $group === 'V1' ? null : 2,
                $group === 'V1'
            ));
            if ($group === 'V4') {
                self::assertFalse($service->show($id)['summary']['ready']);
                $this->report($service, $id);
            }
            self::assertTrue($service->show($id)['summary']['ready']);
        }
    }

    public function testChangedReportedResultStartsAnAmendmentDeadlineWhichRepeatedReviewsCannotExtend(): void
    {
        [$f, $id, $service] = $this->context('V4');
        $this->save($service, $id, 'verification_request', $this->request());
        $this->save($service, $id, 'verification_result', $this->reviewInput(1, false));
        $this->report($service, $id);
        $new = $this->reviewInput(3, false);
        $new['reviewed_on'] = '2026-08-09';
        $new['aware_on'] = '2026-08-07';
        $this->save($service, $id, 'verification_result', $new);
        self::assertSame('2026-09-06', $service->show($id)['summary']['reporting']['due_on']);
        $new['aware_on'] = '2026-08-08';
        $this->save($service, $id, 'verification_result', $new);
        self::assertSame('2026-09-06', $service->show($id)['summary']['reporting']['due_on']);
        $this->report($service, $id, '2026-08-10', 'FICTIONAL.CORRECTED.FPP');
        $r = $service->show($id);
        self::assertCount(2, $r['summary']['reports']);
        self::assertFalse($r['summary']['ready']);
        self::assertFalse($r['summary']['reporting']['pending']);
    }

    public function testHigherSourceAndRematchingInvalidateAssessmentButKeepFirstRequestAndReportingHistory(): void
    {
        [$f, $id, $service, $source] = $this->context('V4');
        $this->save($service, $id, 'verification_request', $this->request());
        $this->save($service, $id, 'verification_result', $this->reviewInput(1, false));
        $this->report($service, $id);
        $source['number'] = 2;
        $source['transaction_uuid'] = $f::source(2)['transaction_uuid'];
        $source['verification'] = 'V5';
        $f->service->receive($source);
        self::assertFalse($service->show($id)['summary']['ready']);
        $request = $this->request();
        $request['requested_on'] = '2026-08-08';
        $this->save($service, $id, 'verification_request', $request);
        self::assertSame('2026-08-01', $service->show($id)['summary']['reporting']['first_requested_on']);
        $input = $this->reviewInput();
        $input['reviewed_on'] = '2026-08-09';
        $this->save($service, $id, 'verification_result', $input);
        self::assertTrue($service->show($id)['summary']['ready']);
        $f->decide($id, $service->show($id)['version'], 'matched', $f->person->institutionalId->value);
        self::assertFalse($service->show($id)['summary']['ready']);
        self::assertCount(1, $service->show($id)['summary']['reports']);
    }

    public function testRequestCorrectionAndVoidRetainOriginalHistoryAndRequireAFreshAssessment(): void
    {
        [$f, $id, $service] = $this->context();
        $this->save($service, $id, 'verification_request', $this->request());
        $idRequest = $service->show($id)['summary']['requests'][0]['request_id'];
        $request = $this->request();
        $request['request_id'] = $idRequest;
        $request['requested_on'] = '2026-07-30';
        $this->save($service, $id, 'verification_request', $request);
        self::assertSame('2026-09-28', $service->show($id)['summary']['reporting']['due_on']);
        $this->save($service, $id, 'verification_void', ['request_id' => $idRequest, 'voided_on' => '2026-08-09']);
        $r = $service->show($id);
        self::assertTrue($r['summary']['requests'][0]['voided']);
        self::assertSame('2026-08-01', $r['history'][2]['data']['requested_on']);
        self::assertFalse($r['summary']['ready']);
    }

    public function testCompletedVerificationDoesNotClearRejectsOrCFlagsAndCannotBeSelfWaived(): void
    {
        [$f, $id, $service, $source] = $this->context();
        $this->save($service, $id, 'verification_request', $this->request());
        $this->save($service, $id, 'verification_result', $this->reviewInput());
        $this->report($service, $id);
        $source['number'] = 2;
        $source['transaction_uuid'] = $f::source(2)['transaction_uuid'];
        $source['c_flag'] = true;
        $source['rejects'] = ['13'];
        $f->service->receive($source);
        $this->save($service, $id, 'verification_result', $this->reviewInput());
        self::assertTrue($service->show($id)['summary']['ready']);
        $this->expectException(\InvalidArgumentException::class);
        $f->decide($id, $service->show($id)['version'], 'reviewed', 'reviewed');
    }

    public function testReceiptRetriesRemainOriginalAfterExpiryAndSourceChangesButRequireCurrentAuthority(): void
    {
        [$f, $id, $service, $source] = $this->context();
        $input = $this->request();
        $reason = 'Fictional original request receipt.';
        $r = $service->review($id, 2, 'verification_request', $input, $reason, true);
        $op = new EntityId($r['operation_id']);
        $saved = $service->confirm($id, 2, 'verification_request', $input, $reason, true, $op, $r['review_token']);
        $f->sis->clock->time = $f->sis->clock->time->modify('+1 day');
        $source['number'] = 2;
        $source['transaction_uuid'] = $f::source(2)['transaction_uuid'];
        $f->service->receive($source);
        self::assertSame($saved, $service->confirm(
            $id,
            2,
            'verification_request',
            $input,
            $reason,
            true,
            $op,
            $r['review_token']
        ));
        $p = $f->sis->sql->one('sis_access_permissions', ['name' => \Domain\Aid\Service\IsirAuthority::VERIFY]);
        $f->roles->assign(
            \Domain\Access\Enum\GrantKind::UserPermission,
            $f->sis->access->actor,
            new EntityId($p['id']),
            false
        );
        $this->expectException(\Domain\Shared\Exception\AccessDeniedException::class);
        $service->confirm($id, 2, 'verification_request', $input, $reason, true, $op, $r['review_token']);
    }

    public function testChangedSourceInvalidatesAReviewedVerificationActionAndAFutureDateIsRefused(): void
    {
        [$f, $id, $service, $source] = $this->context();
        $input = $this->request();
        $input['requested_on'] = '2026-08-11';
        try {
            $service->review($id, 2, 'verification_request', $input, 'Fictional future request.', true);
            self::fail('A future action was recorded as already performed.');
        } catch (\InvalidArgumentException) {
            self::assertSame(2, $service->show($id)['version']);
        }
        $input = $this->request();
        $reason = 'Fictional source-bound review.';
        $r = $service->review($id, 2, 'verification_request', $input, $reason, true);
        $source['number'] = 2;
        $source['transaction_uuid'] = $f::source(2)['transaction_uuid'];
        $f->service->receive($source);
        $this->expectException(\Domain\Shared\Exception\ConcurrentModificationException::class);
        $service->confirm(
            $id,
            2,
            'verification_request',
            $input,
            $reason,
            true,
            new EntityId($r['operation_id']),
            $r['review_token']
        );
    }

    public function testMandatoryAuditIdentityAuthorityAndExpiryChangesRollbackVerification(): void
    {
        foreach (['identity', 'authority', 'expiry'] as $change) {
            [$f, $id, $service] = $this->context();
            $input = $this->request();
            $reason = 'Fictional final verification fence.';
            $r = $service->review($id, 2, 'verification_request', $input, $reason, true);
            $callback = static function () use ($f, $change): void {
                if ($change === 'identity') {
                    $f->sis->sql->update('sis_persons', ['family_name' => 'Changed'], ['id' => $f->person->id->value]);
                } elseif ($change === 'authority') {
                    $p = $f->sis->sql->one(
                        'sis_access_permissions',
                        ['name' => \Domain\Aid\Service\IsirAuthority::VERIFY]
                    );
                    $f->roles->assign(
                        \Domain\Access\Enum\GrantKind::UserPermission,
                        $f->sis->access->actor,
                        new EntityId($p['id']),
                        false
                    );
                } else {
                    $f->sis->clock->time = $f->sis->clock->time->modify('+20 minutes');
                }
            };
            $audit = new class ($f->sis->audit, $callback) implements \Domain\Audit\Repository\AuditTrail {
                public function __construct(
                    private \Domain\Audit\Repository\AuditTrail $inner,
                    private \Closure $callback
                ) {
                }
                public function record(EntityId $actor, string $action, EntityId $subject): void
                {
                    $this->inner->record($actor, $action, $subject);
                    if ($action === 'isir.verification_recorded') {
                        ($this->callback)();
                    }
                }
                public function forSubject(EntityId $subject): array
                {
                    return $this->inner->forSubject($subject);
                }
            };
            try {
                $f->verification($audit)->confirm(
                    $id,
                    2,
                    'verification_request',
                    $input,
                    $reason,
                    true,
                    new EntityId($r['operation_id']),
                    $r['review_token']
                );
                self::fail('A final verification fence was bypassed.');
            } catch (AccessDeniedException | ConcurrentModificationException) {
                self::assertSame(2, $service->show($id)['version']);
                self::assertSame([], $service->show($id)['summary']['requests']);
            }
        }
    }

    public function testLateAndUnsuccessfulReportingRemainFactsAndUnsupportedCodesAreRejected(): void
    {
        [$f, $id, $service] = $this->context('V4');
        $this->save($service, $id, 'verification_request', $this->request());
        $this->save($service, $id, 'verification_result', $this->reviewInput(5, false));
        $f->sis->clock->time = $f->sis->clock->time->modify('+3 months');
        $this->report($service, $id, '2026-10-01');
        $r = $service->show($id);
        self::assertSame('2026-09-30', $r['summary']['reports'][0]['due_on']);
        self::assertFalse($r['summary']['ready']);
        $this->expectException(\InvalidArgumentException::class);
        $this->save($service, $id, 'verification_result', $this->reviewInput(4, false));
    }
    public function testAlreadyHeldEvidenceDoesNotRequireAnInventedRequestOrInitialReportingDeadline(): void
    {
        [$f, $id, $service] = $this->context('V4');
        $input = $this->reviewInput(1, false);
        $input['existing_evidence'] = true;
        $this->save($service, $id, 'verification_result', $input);
        $r = $service->show($id);
        self::assertSame([], $r['summary']['requests']);
        self::assertNull($r['summary']['reporting']['due_on']);
        self::assertTrue($r['summary']['ready']);
        $this->report($service, $id);
        self::assertNull($service->show($id)['summary']['reports'][0]['due_on']);
    }

    public function testFinancialOnlyRequestsDoNotCreateAnIdentityReportingClock(): void
    {
        [$f, $id, $service] = $this->context();
        $request = $this->request();
        $request['identity_requested'] = false;
        $this->save($service, $id, 'verification_request', $request);
        self::assertNull($service->show($id)['summary']['reporting']['due_on']);
        $this->expectException(\InvalidArgumentException::class);
        $this->save($service, $id, 'verification_result', $this->reviewInput(5));
    }

    public function testChangedVoluntarilyReportedResultStillRequiresAReportingUpdate(): void
    {
        [$f, $id, $service] = $this->context('V4');
        $input = $this->reviewInput(1, false);
        $input['existing_evidence'] = true;
        $this->save($service, $id, 'verification_result', $input);
        $this->report($service, $id);
        $input['identity_code'] = 3;
        $input['aware_on'] = '2026-08-07';
        $input['reviewed_on'] = '2026-08-08';
        $this->save($service, $id, 'verification_result', $input);
        self::assertSame('2026-09-06', $service->show($id)['summary']['reporting']['due_on']);
        self::assertFalse($service->show($id)['summary']['ready']);
    }

    public function testExistingEvidenceDoesNotEraseAnActualIdentityRequestOrItsDeadline(): void
    {
        [$f, $id, $service] = $this->context();
        $this->save($service, $id, 'verification_request', $this->request());
        $input = $this->reviewInput();
        $input['existing_evidence'] = true;
        $this->save($service, $id, 'verification_result', $input);
        self::assertSame('2026-09-30', $service->show($id)['summary']['reporting']['due_on']);
        self::assertFalse($service->show($id)['summary']['ready']);
    }

    public function testCorrectingWhatWasRequestedRetainsTheOriginalActionAndUpdatesTheDeadline(): void
    {
        [$f, $id, $service] = $this->context();
        $this->save($service, $id, 'verification_request', $this->request());
        $input = $this->request();
        $input['request_id'] = $service->show($id)['summary']['requests'][0]['request_id'];
        $input['identity_requested'] = false;
        $this->save($service, $id, 'verification_request', $input);
        $r = $service->show($id);
        self::assertNull($r['summary']['reporting']['due_on']);
        self::assertTrue($r['history'][2]['data']['identity_requested']);
        self::assertFalse($r['history'][3]['data']['identity_requested']);
    }

    public function testVerificationUsesTheSelectedAwardYearAndCannotReuseAnotherYearsResult(): void
    {
        [$f, $id, $service, $source] = $this->context('V4');
        $input = $this->reviewInput(2, false);
        $input['existing_evidence'] = true;
        $this->save($service, $id, 'verification_result', $input);
        $earlier = $service->show($id);
        $source['year'] = 2027;
        $other = IsirSchema::id($source);
        $f->service->receive($source);
        $f->decide($other, 1, 'matched', $f->person->institutionalId->value);
        self::assertFalse($service->show($other)['summary']['ready']);
        $this->save($service, $other, 'verification_result', $input);
        $later = $service->show($other);
        self::assertSame(2027, $later['summary']['current_result']['rules']['award_year']);
        self::assertSame($earlier['state'], $service->show($id)['state']);
        $this->expectException(\Domain\Shared\Exception\RecordNotFoundException::class);
        $this->save($service, $other, 'verification_report', [
            'result_id' => $earlier['summary']['current_result']['result_id'],
            'reported_on' => '2026-08-06', 'reference' => 'FICTIONAL.WRONG.YEAR',
        ]);
    }
}
