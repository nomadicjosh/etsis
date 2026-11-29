<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\ValueObject\IsirExclusion;
use Domain\Aid\ValueObject\IsirSchema;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\IsirFixture;

final class IsirExclusionTest extends TestCase
{
    private function context(string $group = 'V1', int $year = 2026): array
    {
        require_once dirname(__DIR__) . '/Support/IsirFixture.php';
        $f = new IsirFixture();
        $source = $f::source();
        $source['verification'] = $group;
        $source['year'] = $year;
        $id = IsirSchema::id($source);
        $f->service->receive($source);
        $f->decide($id, 1, 'matched', $f->person->institutionalId->value);
        return [$f, $id, $f->verification(), $source];
    }

    private function input(string $ground = 'unsubsidized_only'): array
    {
        return ['ground' => $ground, 'acted_on' => '2026-08-10', 'reference' => 'FICTIONAL.EXCLUSION',
            'facts' => IsirExclusion::catalog()[$ground]['facts'],
            'external_transaction' => $ground === 'verified_elsewhere' ? 3 : null];
    }

    private function save($service, EntityId $id, string $action, array $input): array
    {
        $version = $service->show($id)['version'];
        $reason = 'Fictional evidence reviewed in approved custody.';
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

    private function voidInput(array $e): array
    {
        return ['exclusion_id' => $e['exclusion_id'], 'acted_on' => '2026-08-10',
            'reference' => 'FICTIONAL.CORRECTION'];
    }

    private function resultInput(bool $financial = true, ?int $code = null): array
    {
        return ['reviewed_on' => '2026-08-10', 'reference' => 'FICTIONAL.REMAINING',
            'financial_complete' => $financial, 'identity_code' => $code, 'aware_on' => null,
            'existing_evidence' => true];
    }

    public static function grounds(): iterable
    {
        foreach (IsirExclusion::catalog() as $ground => $rule) {
            yield $ground => [$ground, $rule['scope']];
        }
    }

    #[DataProvider('grounds')]
    public function testReviewedGroundsRetainTheirExactScopeAndEvidenceConditions(string $ground, string $scope): void
    {
        [$f, $id, $service, $source] = $this->context();
        $this->save($service, $id, 'verification_excluded', $this->input($ground));
        $r = $service->show($id);
        self::assertSame($scope, $r['summary']['current_exclusion']['scope']);
        self::assertSame(in_array($scope, ['all', 'financial'], true), $r['summary']['ready']);
        self::assertSame(LedgerSchema::hash($source), LedgerSchema::hash($r['state']['transactions'][1]));
        self::assertSame('pending', $r['state']['disposition']);
        if (in_array($scope, ['parents', 'spouse'], true)) {
            $this->save($service, $id, 'verification_result', $this->resultInput());
            $r = $service->show($id);
            self::assertTrue($r['summary']['ready']);
            self::assertSame(
                $r['summary']['current_exclusion']['exclusion_id'],
                $r['summary']['current_result']['exclusion_id']
            );
        }
        $f->decide($id, $r['version'], 'reviewed', 'reviewed');
        self::assertSame('reviewed', $f->service->show($id)['state']['disposition']);
    }

    public function testUnsubsidizedExclusionLeavesV4V5IdentityAndActualReportingRequired(): void
    {
        foreach (['V4', 'V5'] as $group) {
            [$f, $id, $service] = $this->context($group);
            $this->save($service, $id, 'verification_request', ['request_id' => null,
                'requested_on' => '2026-08-01', 'reference' => 'FICTIONAL.IDENTITY', 'identity_requested' => true]);
            $this->save($service, $id, 'verification_excluded', $this->input());
            self::assertFalse($service->show($id)['summary']['ready']);
            $this->save($service, $id, 'verification_result', $this->resultInput(false, 2));
            $r = $service->show($id);
            self::assertFalse($r['summary']['ready']);
            self::assertSame('2026-09-30', $r['summary']['reporting']['due_on']);
            $this->save($service, $id, 'verification_report', [
                'result_id' => $r['summary']['current_result']['result_id'], 'reported_on' => '2026-08-10',
                'reference' => 'FICTIONAL.FPP',
            ]);
            self::assertTrue($service->show($id)['summary']['ready']);
        }
    }

    public function testWholeApplicationExclusionDoesNotEraseAnIdentityRequestOrKnownSourceProblems(): void
    {
        [$f, $id, $service] = $this->context('V5');
        $this->save($service, $id, 'verification_request', ['request_id' => null,
            'requested_on' => '2026-08-01', 'reference' => 'FICTIONAL.IDENTITY', 'identity_requested' => true]);
        $this->save($service, $id, 'verification_excluded', $this->input('verified_elsewhere'));
        self::assertFalse($service->show($id)['summary']['ready']);
        self::assertSame('2026-09-30', $service->show($id)['summary']['reporting']['due_on']);
        $source = $f::source(2);
        $source['verification'] = 'V1';
        $source['rejects'] = ['13'];
        $source['c_flag'] = true;
        $source['sai'] = null;
        $source['status'] = 'Processed with Action Required';
        $f->service->receive($source);
        $this->save($service, $id, 'verification_excluded', $this->input('not_recipient'));
        $r = $service->show($id);
        foreach (['rejects', 'c_flag_review', 'sai', 'status', 'identity_reporting'] as $blocker) {
            self::assertContains($blocker, $r['resolution_summary']['blockers']);
        }
        $this->expectException(\InvalidArgumentException::class);
        $f->decide($id, $r['version'], 'reviewed', 'reviewed');
    }

    public function testNonrecipientExclusionsAllowActualUnsuccessfulReportingWithoutInventingIdentitySuccess(): void
    {
        foreach (['student_death', 'not_recipient', 'post_enrollment', 'verified_elsewhere', 'disaster'] as $ground) {
            [$f, $id, $service] = $this->context('V4');
            $this->save($service, $id, 'verification_request', ['request_id' => null,
                'requested_on' => '2026-08-01', 'reference' => 'FICTIONAL.IDENTITY', 'identity_requested' => true]);
            $this->save($service, $id, 'verification_result', $this->resultInput(false, 5));
            $result = $service->show($id)['summary']['current_result'];
            $this->save($service, $id, 'verification_excluded', $this->input($ground));
            self::assertFalse($service->show($id)['summary']['ready']);
            $this->save($service, $id, 'verification_report', ['result_id' => $result['result_id'],
                'reported_on' => '2026-08-10', 'reference' => 'FICTIONAL.FPP.ACTUAL']);
            $r = $service->show($id);
            self::assertSame(
                in_array($ground, ['student_death', 'not_recipient', 'post_enrollment'], true),
                $r['summary']['ready']
            );
            self::assertSame(5, $r['summary']['reports'][0]['code']);
            self::assertSame('2026-09-30', $r['summary']['reports'][0]['due_on']);
        }
    }

    public function testVoidRetainsOriginalFactsAndDoesNotRestoreAnEarlierResult(): void
    {
        [$f, $id, $service] = $this->context();
        $this->save($service, $id, 'verification_result', $this->resultInput());
        $old = $service->show($id)['history'];
        $this->save($service, $id, 'verification_excluded', $this->input('parents_abroad'));
        $r = $service->show($id);
        self::assertFalse($r['summary']['ready']);
        $this->save($service, $id, 'verification_result', $this->resultInput());
        self::assertTrue($service->show($id)['summary']['ready']);
        $this->save($service, $id, 'exclusion_voided', $this->voidInput($r['summary']['current_exclusion']));
        $r = $service->show($id);
        self::assertNull($r['summary']['current_exclusion']);
        self::assertNull($r['summary']['current_result']);
        self::assertTrue($r['summary']['exclusions'][0]['voided']);
        self::assertSame($old, array_slice($r['history'], 0, count($old)));
        self::assertCount(2, $r['summary']['results']);
        $this->save($service, $id, 'verification_excluded', $this->input('spouse_abroad'));
        self::assertCount(2, $service->show($id)['summary']['exclusions']);
    }

    public function testSourceMatchAndRequestChangesRequireDeliberateReassessment(): void
    {
        foreach (['source', 'match', 'request'] as $change) {
            [$f, $id, $service] = $this->context();
            $this->save($service, $id, 'verification_excluded', $this->input());
            if ($change === 'source') {
                $source = $f::source(2);
                $source['verification'] = 'V1';
                $f->service->receive($source);
            } elseif ($change === 'match') {
                $f->decide($id, 3, 'matched', $f->person->institutionalId->value);
            } else {
                $this->save($service, $id, 'verification_request', ['request_id' => null,
                    'requested_on' => '2026-08-10', 'reference' => 'FICTIONAL.REQUEST', 'identity_requested' => false]);
            }
            $r = $service->show($id);
            self::assertFalse($r['summary']['ready']);
            self::assertNull($r['summary']['current_exclusion']);
            self::assertFalse($r['summary']['exclusions'][0]['voided']);
            $this->save($service, $id, 'verification_excluded', $this->input());
            self::assertTrue($service->show($id)['summary']['ready']);
        }
    }

    public function testMissingConditionsUnknownGroundExtraDataAndInventedDatesAreRejected(): void
    {
        [$f, $id, $service] = $this->context();
        $valid = $this->input('verified_elsewhere');
        $bad = [];
        $bad[] = array_replace($valid, ['facts' => []]);
        $bad[] = array_replace($valid, ['facts' => [...$valid['facts'], $valid['facts'][0]]]);
        $bad[] = array_replace($valid, ['ground' => 'staff_waiver']);
        $bad[] = array_replace($valid, ['external_transaction' => null]);
        $bad[] = array_replace($valid, ['external_transaction' => 100]);
        $bad[] = $valid + ['tax_information' => 'Forbidden input'];
        $bad[] = array_replace($valid, ['acted_on' => '2026-08-08']);
        $bad[] = array_replace($valid, ['acted_on' => '2099-01-01']);
        foreach ($bad as $input) {
            try {
                $service->review($id, 2, 'verification_excluded', $input, 'Fictional bad proposal.', true);
                self::fail('Unsupported exclusion was accepted.');
            } catch (\InvalidArgumentException) {
                self::assertSame(2, $service->show($id)['version']);
            }
        }
        $this->save($service, $id, 'verification_excluded', $valid);
        $this->expectException(\InvalidArgumentException::class);
        $this->save($service, $id, 'verification_excluded', $valid);
    }

    public function testSourceClearancePinsTheActualExclusionAndReopensAfterItsCorrection(): void
    {
        [$f, $id, $service] = $this->context();
        $this->save($service, $id, 'verification_excluded', $this->input());
        $this->save($service, $id, 'source_clearance', ['acted_on' => '2026-08-10',
            'reference' => 'FICTIONAL.SOURCE.REVIEW', 'c_resolved' => false]);
        $r = $service->show($id);
        self::assertTrue($r['resolution_summary']['intake_ready']);
        $clearance = $r['resolution_summary']['current_clearance'];
        $this->save($service, $id, 'exclusion_voided', $this->voidInput($r['summary']['current_exclusion']));
        $r = $service->show($id);
        self::assertFalse($r['resolution_summary']['intake_ready']);
        self::assertNull($r['resolution_summary']['current_clearance']);
        self::assertSame($clearance, $r['resolution_summary']['clearances'][0]);
        self::assertContains('verification', $r['resolution_summary']['blockers']);
    }

    public function testOriginalRetrySurvivesCorrectionSourceChangeAndExpiryButNotEditedIntent(): void
    {
        [$f, $id, $service] = $this->context();
        $input = $this->input();
        $reason = 'Fictional original exclusion.';
        $review = $service->review($id, 2, 'verification_excluded', $input, $reason, true);
        $confirm = fn(array $i): array => $service->confirm(
            $id,
            2,
            'verification_excluded',
            $i,
            $reason,
            true,
            new EntityId($review['operation_id']),
            $review['review_token']
        );
        $saved = $confirm($input);
        $exclusion = $service->show($id)['summary']['current_exclusion'];
        $this->save($service, $id, 'exclusion_voided', $this->voidInput($exclusion));
        $source = $f::source(2);
        $source['verification'] = 'V5';
        $f->service->receive($source);
        $f->sis->clock->time = $f->sis->clock->time->modify('+21 minutes');
        self::assertSame($saved, $confirm($input));
        self::assertSame(5, $service->show($id)['version']);
        $this->expectException(AccessDeniedException::class);
        $confirm(array_replace($input, ['reference' => 'FICTIONAL.EDITED']));
    }

    public function testASecondReviewCannotReplaceAConcurrentAcceptedExclusion(): void
    {
        [$f, $id, $service] = $this->context();
        $input = $this->input();
        $r = $service->review($id, 2, 'verification_excluded', $input, 'Fictional concurrent review.', true);
        $this->save($service, $id, 'verification_excluded', $input);
        $this->expectException(ConcurrentModificationException::class);
        $service->confirm(
            $id,
            2,
            'verification_excluded',
            $input,
            'Fictional concurrent review.',
            true,
            new EntityId($r['operation_id']),
            $r['review_token']
        );
    }

    public function testReviewedYearsAreIndependentAndFutureRulesAreNotAssumed(): void
    {
        [$f, $id, $service] = $this->context(year: 2027);
        $this->save($service, $id, 'verification_excluded', $this->input());
        self::assertSame(2027, $service->show($id)['summary']['current_exclusion']['rules']['award_year']);
        $source = $f::source();
        $source['verification'] = 'V1';
        $source['year'] = 2028;
        $other = IsirSchema::id($source);
        $f->service->receive($source);
        $f->decide($other, 1, 'matched', $f->person->institutionalId->value);
        self::assertNull($service->show($other)['summary']['current_exclusion']);
        $this->expectException(\InvalidArgumentException::class);
        $this->save($service, $other, 'verification_excluded', $this->input());
    }

    public function testFinalAuditAuthorityIdentityAndExpiryFencesRollBackNewExclusions(): void
    {
        foreach (['audit', 'authority', 'identity', 'expiry'] as $change) {
            [$f, $id, $service] = $this->context();
            $input = $this->input();
            $reason = 'Fictional final exclusion fence.';
            $r = $service->review($id, 2, 'verification_excluded', $input, $reason, true);
            $audit = new class ($f, $change) implements AuditTrail {
                public function __construct(private IsirFixture $f, private string $change)
                {
                }
                public function record(EntityId $actor, string $action, EntityId $subject): void
                {
                    $this->f->sis->audit->record($actor, $action, $subject);
                    if ($action !== 'isir.verification_recorded') {
                        return;
                    }
                    if ($this->change === 'audit') {
                        throw new \RuntimeException('Fictional required audit unavailable.');
                    }
                    if ($this->change === 'identity') {
                        $this->f->sis->sql->update(
                            'sis_persons',
                            ['family_name' => 'Changed'],
                            ['id' => $this->f->person->id->value]
                        );
                    } elseif ($this->change === 'expiry') {
                        $this->f->sis->clock->time = $this->f->sis->clock->time->modify('+20 minutes');
                    } else {
                        $p = $this->f->sis->sql->one('sis_access_permissions', ['name' => 'sis:isir:verify']);
                        $this->f->roles->assign(
                            \Domain\Access\Enum\GrantKind::UserPermission,
                            $this->f->sis->access->actor,
                            new EntityId($p['id']),
                            false
                        );
                    }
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
                    'verification_excluded',
                    $input,
                    $reason,
                    true,
                    new EntityId($r['operation_id']),
                    $r['review_token']
                );
                self::fail('A final exclusion fence was bypassed.');
            } catch (\RuntimeException | AccessDeniedException | ConcurrentModificationException) {
                self::assertSame(2, $service->show($id)['version']);
                self::assertNull($service->show($id)['summary']['current_exclusion']);
            }
        }
    }
}
