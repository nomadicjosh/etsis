<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\TermNeedFixture;

final class TermNeedTest extends TestCase
{
    private function fixture(): TermNeedFixture
    {
        require_once dirname(__DIR__) . '/Support/TermNeedFixture.php';
        return new TermNeedFixture();
    }

    public function testReviewedIsirCostsAndAssistanceAreRetainedWithoutPostingMoneyAndOwnerSourcesStayPrivate(): void
    {
        $f = $this->fixture();
        $s = $f->cost->aid->g->sis;
        $money = [$s->sql->rows('sis_journals'), $s->sql->rows('sis_student_accounts')];
        $id = new EntityId($f->save()['id']);
        $r = $f->cost->service->show($id);
        self::assertSame(55000, $r['definition']['need_review']['result']['remaining_need_minor']);
        self::assertSame(0, $r['definition']['need_review']['result']['effective_sai_minor']);
        self::assertTrue($r['need_source_current']);
        self::assertSame($money, [$s->sql->rows('sis_journals'), $s->sql->rows('sis_student_accounts')]);
        $f->cost->aid->asOwner();
        $owner = $f->cost->service->show($id, 'owner');
        self::assertSame(55000, $owner['current']['need_review']['result']['remaining_need_minor']);
        $json = json_encode($owner, JSON_THROW_ON_ERROR);
        $private = ['PRIVATE', 'source_id', 'coordination', 'pursuit_id', 'sai_minor', 'qualified', 'event_id'];
        foreach ($private as $secret) {
            self::assertStringNotContainsString($secret, $json);
        }
    }

    public function testNewIsirTransactionsRequireReassessmentAndPreserveTheOriginalNumbers(): void
    {
        $f = $this->fixture();
        $id = new EntityId($f->save()['id']);
        $before = $f->cost->service->show($id)['definition'];
        $source = \Tests\Support\IsirFixture::source(2);
        $source['sai'] = 100;
        $f->isir->receive($source);
        self::assertFalse($f->cost->service->show($id)['need_source_current']);
        self::assertSame($before, $f->cost->service->show($id)['definition']);
        $this->reject(fn() => $f->save($id, 1), \InvalidArgumentException::class);
        $f->decide('reviewed', 'reviewed');
        $f->save($id, 1);
        $r = $f->cost->service->show($id);
        self::assertSame(45000, $r['definition']['need_review']['result']['remaining_need_minor']);
        self::assertSame($before, $r['history'][0]['definition']);
    }

    public function testWithdrawalsAndExplicitNeedRemovalRetainHistoricalReviews(): void
    {
        $f = $this->fixture();
        $id = new EntityId($f->save()['id']);
        $before = $f->cost->service->show($id)['definition']['need_review'];
        $plain = $f->cost->assignment();
        $this->reject(fn() => $f->save($id, 1, $plain), \InvalidArgumentException::class);
        $f->save($id, 1, $plain + ['need_removed' => true]);
        $r = $f->cost->service->show($id);
        self::assertArrayNotHasKey('need_review', $r['definition']);
        self::assertSame($before, $r['history'][0]['definition']['need_review']);
        $f->save($id, 2);
        $plain['active'] = false;
        $f->save($id, 3, $plain);
        $r = $f->cost->service->show($id);
        self::assertFalse($r['definition']['active']);
        self::assertEquals($before, $r['definition']['need_review']);
    }

    public function testCurrentIsirDutyProtectsChoicesWritesRetriesAndRawStaffNeedData(): void
    {
        $f = $this->fixture();
        $s = $f->cost->aid->g->sis;
        $input = $f->assignment();
        $reason = 'Fictional original need review.';
        $review = $f->cost->service->review(null, 0, $f->cost->aid->account, $input, $reason);
        $confirm = fn() => $f->cost->service->confirm(
            new EntityId($review['proposal']['id']),
            0,
            $f->cost->aid->account,
            $input,
            $reason,
            new EntityId($review['operation_id']),
            $review['review_token']
        );
        $receipt = $confirm();
        $lookup = fn() => $f->cost->service->receipt(
            new EntityId($receipt['id']),
            $f->cost->aid->account,
            new EntityId($review['operation_id'])
        );
        self::assertSame($receipt['event_id'], $lookup()['event_id']);
        $permission = $s->sql->one('sis_access_permissions', ['name' => \Domain\Aid\Service\IsirService::READ]);
        $f->cost->aid->g->roles->assign(
            \Domain\Access\Enum\GrantKind::UserPermission,
            $s->access->actor,
            new EntityId($permission['id']),
            false
        );
        $r = $f->cost->service->show(new EntityId($receipt['id']));
        self::assertTrue($r['need_restricted']);
        self::assertArrayNotHasKey('need_review', $r['definition']);
        self::assertStringNotContainsString('sai', json_encode($r, JSON_THROW_ON_ERROR));
        $this->reject($lookup, \Domain\Shared\Exception\AccessDeniedException::class);
        $this->reject($confirm, \Domain\Shared\Exception\AccessDeniedException::class);
        $this->reject(
            fn() => $f->cost->service->needChoices($f->cost->aid->account, 'isir', 2026),
            \Domain\Shared\Exception\AccessDeniedException::class
        );
        $this->reject(
            fn() => $f->save(new EntityId($receipt['id']), 1),
            \Domain\Shared\Exception\AccessDeniedException::class
        );
        $withdraw = $f->cost->assignment();
        $withdraw['active'] = false;
        $this->reject(
            fn() => $f->save(new EntityId($receipt['id']), 1, $withdraw),
            \Domain\Shared\Exception\AccessDeniedException::class
        );
    }

    public function testChangedSourceAfterFinalAuditRollsBackTheWholeReview(): void
    {
        $f = $this->fixture();
        $s = $f->cost->aid->g->sis;
        $input = $f->assignment();
        $reason = 'Fictional reviewed financial need.';
        $review = $f->cost->service->review(null, 0, $f->cost->aid->account, $input, $reason);
        $audit = new class ($f) implements \Domain\Audit\Repository\AuditTrail {
            public function __construct(private TermNeedFixture $fixture)
            {
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action === 'attendance_budget.recorded') {
                    $this->fixture->isir->receive(\Tests\Support\IsirFixture::source(2));
                }
            }
        };
        $before = $s->sql->rows('sis_history_events');
        $this->reject(
            fn() => $f->cost->make($audit)->confirm(
                new EntityId($review['proposal']['id']),
                0,
                $f->cost->aid->account,
                $input,
                $reason,
                new EntityId($review['operation_id']),
                $review['review_token']
            ),
            \InvalidArgumentException::class
        );
        self::assertSame($before, $s->sql->rows('sis_history_events'));
        self::assertNull($f->cost->ledger->load(new EntityId($review['proposal']['id'])));
    }

    public function testAcceptedOriginalRetryDoesNotRecalculateAfterLaterSourceAndCostChanges(): void
    {
        $f = $this->fixture();
        $input = $f->assignment();
        $reason = 'Fictional exact need review.';
        $r = $f->cost->service->review(null, 0, $f->cost->aid->account, $input, $reason);
        $confirm = fn() => $f->cost->service->confirm(
            new EntityId($r['proposal']['id']),
            0,
            $f->cost->aid->account,
            $input,
            $reason,
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        $receipt = $confirm();
        $f->isir->receive(\Tests\Support\IsirFixture::source(2));
        $f->cost->aid->g->sis->clock->time = $f->cost->aid->g->sis->clock->time->modify('+21 minutes');
        $before = $f->cost->aid->g->sis->sql->rows('sis_history_events');
        self::assertSame($receipt, $confirm());
        self::assertSame($before, $f->cost->aid->g->sis->sql->rows('sis_history_events'));
    }

    public function testForeignPursuitAndUnqualifiedInputsCannotSupplyAReview(): void
    {
        $f = $this->fixture();
        $s = $f->cost->aid->g->sis;
        $other = $s->student();
        $foreign = $s->sql->rows('sis_student_programs', ['student_id' => $other->id->value], 1)[0];
        $input = $f->assignment();
        $input['need_review']['pursuit_id'] = $foreign['id'];
        $this->reject(fn() => $f->save(input: $input), \Domain\Shared\Exception\AccessDeniedException::class);
        $input = $f->assignment();
        $input['need_review']['qualified'] = false;
        $this->reject(fn() => $f->save(input: $input), \InvalidArgumentException::class);
        $input = $f->assignment();
        $input['need_review']['funding_program'] = 'pell';
        $this->reject(fn() => $f->save(input: $input), \InvalidArgumentException::class);
        $pursuits = $f->cost->service->needChoices($f->cost->aid->account, 'pursuits', 2026);
        self::assertSame($f->pursuit->value, $pursuits['items'][0]['id']);
        $sources = $f->cost->service->needChoices($f->cost->aid->account, 'isir', 2026);
        self::assertSame($f->source->value, $sources['items'][0]['id']);
        foreach ([$pursuits, $sources, $f->cost->service->index($f->cost->aid->account)] as $page) {
            self::assertSame($f->cost->aid->student->value, $page['student_id']);
            self::assertSame($f->cost->aid->account->value, $page['account_id']);
        }
        self::assertSame([], $f->cost->service->needChoices($f->cost->aid->account, 'isir', 2027)['items']);
    }

    public function testOpenPersonConflictsInAnotherAwardYearInvalidateFreshNeedUse(): void
    {
        $f = $this->fixture();
        $id = new EntityId($f->save()['id']);
        $s = $f->cost->aid->g->sis;
        $source = \Tests\Support\IsirFixture::source();
        $source['year'] = 2027;
        $other = \Domain\Aid\ValueObject\IsirSchema::id($source);
        $f->isir->receive($source);
        $person = $s->admissions->person($s->admissions->student($f->cost->aid->student)->personId);
        $r = $f->isir->review(
            $other,
            1,
            'matched',
            $person->institutionalId->value,
            'Fictional cross-year match.',
            true
        );
        $f->isir->confirm(
            $other,
            1,
            'matched',
            $person->institutionalId->value,
            'Fictional cross-year match.',
            new EntityId($r['operation_id']),
            $r['review_token'],
            true
        );
        $permission = $s->sql->one('sis_access_permissions', ['name' => \Domain\Aid\Service\IsirAuthority::RESOLVE]);
        $f->cost->aid->g->roles->assign(
            \Domain\Access\Enum\GrantKind::UserPermission,
            $s->access->actor,
            new EntityId($permission['id']),
            true
        );
        $case = new \Domain\Aid\Service\IsirCaseService(
            $f->ledger,
            $s->admissions,
            new \Domain\Aid\Service\IsirAuthority($s->access, $f->cost->aid->g->roles),
            $s->transactions,
            $s->audit,
            $s->clock,
            new \Domain\Shared\Service\ReviewProof($s->dropCipher, $s->clock),
            new \Domain\Aid\Service\IsirCoordination($f->ledger)
        );
        $input = ['acted_on' => '2026-08-10', 'reference' => 'FICTIONAL.PERSON.CONFLICT',
            'title' => 'Fictional cross-year discrepancy', 'affected_years' => [2026, 2027]];
        $review = $case->review($other, 2, 'conflict_opened', $input, 'Fictional known discrepancy.', true);
        $case->confirm(
            $other,
            2,
            'conflict_opened',
            $input,
            'Fictional known discrepancy.',
            true,
            new EntityId($review['operation_id']),
            $review['review_token']
        );
        self::assertFalse($f->cost->service->show($id)['need_source_current']);
        $this->reject(fn() => $f->save($id, 1), \InvalidArgumentException::class);
    }

    public function testCrossAwardYearAndNonUsdNeedScopesAreRefusedWhileEarlierNumbersRemainIntact(): void
    {
        $f = $this->fixture();
        $id = new EntityId($f->save()['id']);
        $d = $f->cost->service->show($id)['definition'];
        $other = $d;
        $other['currency'] = 'EUR';
        $this->reject(
            fn() => \Domain\Aid\ValueObject\TermNeed::validate($d['need_review'], $other),
            \InvalidArgumentException::class
        );
        $other = $d;
        $other['term']['starts_on'] = '2026-06-30';
        $this->reject(
            fn() => \Domain\Aid\ValueObject\TermNeed::validate($d['need_review'], $other),
            \InvalidArgumentException::class
        );
        self::assertSame($d, $f->cost->service->show($id)['definition']);
    }

    private function reject(callable $run, string $class): void
    {
        try {
            $run();
            self::fail('A financial-need source guard did not hold.');
        } catch (\Throwable $e) {
            self::assertInstanceOf($class, $e);
        }
    }
}
