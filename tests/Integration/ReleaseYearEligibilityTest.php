<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\ValueObject\EligibilityRules;
use Domain\Aid\ValueObject\PellReview;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\ReleaseYearEligibilityFixture;

final class ReleaseYearEligibilityTest extends TestCase
{
    private function fixture(): ReleaseYearEligibilityFixture
    {
        require_once dirname(__DIR__) . '/Support/ReleaseYearEligibilityFixture.php';
        return new ReleaseYearEligibilityFixture();
    }

    private function snapshot(ReleaseYearEligibilityFixture $f): array
    {
        $s = $f->f->sap->sap->aid->g->sis;
        $tables = ['sis_history_events', 'sis_history_streams', 'sis_history_operations',
            'sis_aid_eligibility', 'sis_isir_applications', 'sis_access_user_permissions', 'sis_audit',
            'sis_student_accounts', 'sis_journals', 'sis_pell_awards', 'sis_persons', 'sis_terms'];
        return array_combine($tables, array_map($s->sql->rows(...), $tables));
    }

    private function refuses(callable $work, string $type = \InvalidArgumentException::class): void
    {
        try {
            $work();
        } catch (\Throwable $e) {
            self::assertInstanceOf($type, $e);
            return;
        }
        self::fail('An unsupported release-year review succeeded.');
    }

    public function testReleaseYearReviewUsesItsOwnPublishedRulesAndGenuineSourceWithoutCreatingMoney(): void
    {
        $f = $this->fixture();
        $a = $f->f;
        $s = $a->sap->sap->aid->g->sis;
        $before = [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals'),
            $s->sql->rows('sis_pell_awards')];
        $input = $f->input();
        $saved = $a->save(input: $input);
        $r = $a->service->show(new EntityId($saved['id']));
        self::assertSame(2027, $r['definition']['year']);
        self::assertSame(EligibilityRules::catalog(2027)['edition'], $r['definition']['rules']['edition']);
        self::assertSame(PellReview::catalog(2027)['edition'], $r['definition']['pell_review']['rules']['edition']);
        self::assertNotSame(EligibilityRules::catalog(2026)['edition'], $r['definition']['rules']['edition']);
        self::assertSame('clear', $r['summary']['outcome']);
        self::assertSame('clear', $r['summary']['pell_outcome']);
        self::assertTrue($r['sources_current']);
        self::assertSame('1.0', $a->isirLedger->load($a->source)['state']['transactions'][1]['pell']['version']);
        self::assertSame($before, [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals'),
            $s->sql->rows('sis_pell_awards')]);
        $index = $a->service->index($a->sap->sap->aid->student);
        self::assertSame([2027, 2026], $index['years']);
        self::assertSame([2026], $index['calculation_years']);
        $a->sap->sap->aid->asOwner();
        $ownerIndex = $a->service->index($a->sap->sap->aid->student, mode: 'owner');
        self::assertSame([], $ownerIndex['years']);
        self::assertSame([2026], $ownerIndex['calculation_years']);
        $owner = $a->service->show(new EntityId($saved['id']), 'owner');
        self::assertSame(2027, $owner['summary']['year']);
        self::assertArrayNotHasKey('definition', $owner);
        self::assertStringNotContainsString('PRIVATE', json_encode($owner, JSON_THROW_ON_ERROR));
    }

    public function testUnknownReleaseYearEvidenceCanBeRecordedOnlyAsFollowUp(): void
    {
        $f = $this->fixture();
        $input = $f->input();
        $input['pell_review']['findings']['pell_costs'] = [
            'status' => 'unknown', 'reviewed_on' => null, 'reference' => null,
        ];
        $before = $this->snapshot($f);
        $this->refuses(fn() => $f->f->save(input: $input));
        self::assertSame($before, $this->snapshot($f));
        $input['pell_review']['outcome'] = 'follow_up';
        $saved = $f->f->save(input: $input);
        self::assertSame('follow_up', $f->f->service->show(new EntityId($saved['id']))['summary']['pell_outcome']);
    }

    public function testNewYearReviewDoesNotEnableUnknownAwardAmountsOrCopyAnEarlierPeriod(): void
    {
        $f = $this->fixture();
        $a = $f->f;
        $input = $f->input();
        $student = $a->sap->sap->aid->student;
        $c = $a->service->context(
            $student,
            2027,
            new EntityId($input['pursuit_id']),
            new EntityId($input['period_id']),
            new EntityId($input['source_id'])
        );
        self::assertTrue($c['capabilities']['general_review_available']);
        self::assertTrue($c['capabilities']['pell_review_available']);
        self::assertTrue($c['capabilities']['cost_review_available']);
        self::assertSame(2027, $c['cost_rules']['year']);
        self::assertFalse($c['capabilities']['calculations_available']);
        self::assertNull($c['capabilities']['maximum_minor']);
        self::assertNull($c['capabilities']['minimum_minor']);
        self::assertArrayNotHasKey('scheduled_source', $c);
        $bad = $input;
        $bad['year'] = 2026;
        $this->refuses(fn() => $a->save(input: $bad), \Domain\Shared\Exception\AccessDeniedException::class);
        $this->refuses(fn() => \Domain\Aid\ValueObject\PellScheduledAward::catalog(2027));
        $this->refuses(fn() => \Domain\Aid\ValueObject\PellCosts::catalog(2028));
        $this->refuses(fn() => \Domain\Aid\ValueObject\PellTermAward::catalog(2027));
        $this->refuses(fn() => \Domain\Aid\ValueObject\PellAwardYearCatalog::requireAuthorization(2027));
        $s = $a->sap->sap->aid->g->sis;
        foreach (['sis:aid:costs:read', 'sis:finance:read', 'sis:aid:costs:assign'] as $duty) {
            $permission = $s->sql->one('sis_access_permissions', ['name' => $duty]);
            $a->sap->sap->aid->g->roles->assign(
                \Domain\Access\Enum\GrantKind::UserPermission,
                $s->access->actor,
                new EntityId($permission['id']),
                true
            );
        }
        $this->refuses(fn() => $a->service->yearWorklist($student, 2027));
        $this->refuses(fn() => $a->service->choices($student, 'terms', 2028));
    }

    public function testARealLaterIsirPreservesTheOriginalReviewAndExactReceipt(): void
    {
        $f = $this->fixture();
        $a = $f->f;
        $student = $a->sap->sap->aid->student;
        $input = $f->input();
        $r = $a->service->review(null, 0, $student, $input, 'Fictional actual release-year review.');
        $confirm = fn() => $a->service->confirm(
            new EntityId($r['proposal']['id']),
            0,
            $student,
            $input,
            'Fictional actual release-year review.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        $saved = $confirm();
        $original = $a->service->show(new EntityId($saved['id']))['definition'];
        $f->laterSource();
        $s = $a->sap->sap->aid->g->sis;
        $s->clock->time = $s->clock->time->modify('+2 days');
        $view = $a->service->show(new EntityId($saved['id']));
        self::assertFalse($view['sources_current']);
        self::assertSame($original, $view['definition']);
        $before = $s->sql->rows('sis_history_events');
        self::assertSame($saved, $confirm());
        self::assertSame($before, $s->sql->rows('sis_history_events'));
    }

    public function testReleaseYearContextFailsAtomicallyWhenItsRequiredAuditOrScopeChanges(): void
    {
        foreach (['audit', 'authority', 'owner', 'period', 'source', 'version'] as $change) {
            $f = $this->fixture();
            $a = $f->f;
            $s = $a->sap->sap->aid->g->sis;
            $input = $f->input();
            $audit = $this->createMock(\Domain\Audit\Repository\AuditTrail::class);
            $audit->expects(self::once())->method('record')->willReturnCallback(function (
                EntityId $actor,
                string $action
            ) use (
                $change,
                $f,
                $a,
                $s,
                $input
            ): void {
                if ($action !== 'aid_eligibility.context_read') {
                    return;
                }
                match ($change) {
                    'audit' => throw new \RuntimeException('Fictional required context audit failure.'),
                    'authority' => $s->sql->execute(
                        'DELETE FROM sis_access_user_permissions WHERE user_id = ?',
                        [$actor->value]
                    ),
                    'owner' => $s->sql->execute('UPDATE sis_persons SET owner_user_id = NULL'),
                    'period' => $s->sql->update('sis_terms', ['ends_on' => '2027-12-19'], [
                        'id' => $a->sap->next->value,
                    ]),
                    'source' => $f->laterSource(),
                    'version' => $a->save(input: $input),
                };
            });
            $service = $a->make($audit);
            $before = $this->snapshot($f);
            $this->refuses(fn() => $service->context(
                $a->sap->sap->aid->student,
                2027,
                new EntityId($input['pursuit_id']),
                new EntityId($input['period_id']),
                new EntityId($input['source_id'])
            ), match ($change) {
                'audit' => \RuntimeException::class,
                'authority', 'owner' => \Domain\Shared\Exception\AccessDeniedException::class,
                default => \Domain\Shared\Exception\ConcurrentModificationException::class,
            });
            self::assertSame($before, $this->snapshot($f));
        }
    }
}
