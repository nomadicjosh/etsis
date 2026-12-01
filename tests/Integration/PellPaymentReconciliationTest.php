<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\ValueObject\PellPaymentReconciliation;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\IsirFixture;
use Tests\Support\PellReconciliationFixture;

final class PellPaymentReconciliationTest extends TestCase
{
    private function fixture(bool $coordinated = false): PellReconciliationFixture
    {
        require_once dirname(__DIR__) . '/Support/PellReconciliationFixture.php';
        $g = new PellReconciliationFixture();
        if ($coordinated) {
            $g->f->save(input: $g->current());
        }
        $this->update($g);
        if ($coordinated) {
            $student = $g->f->sap->sap->aid->student;
            $list = $g->f->service->yearWorklist($student, 2026);
            $input = ['year' => 2026, 'source_id' => $g->f->source->value, 'anchor_id' => $list['anchor_id'],
                'inventory_hash' => $list['inventory_hash'], 'reference' => 'FICTIONAL.PRIVATE.INVENTORY',
                'complete_qualified' => true, 'qualified' => true];
            $r = $g->f->service->reviewYear($student, $input, 'Fictional zero basis.');
            $g->f->service->confirmYear(
                $student,
                $input,
                'Fictional zero basis.',
                new EntityId($r['operation_id']),
                $r['review_token']
            );
        } else {
            $g->f->save($g->prior, 1, ['kind' => 'recalculate_pell',
                'source_id' => $g->f->source->value, 'qualified' => true]);
        }
        return $g;
    }

    public function update(PellReconciliationFixture $g, int $number = 2): void
    {
        $source = IsirFixture::source($number);
        $source['sai'] = 14790;
        $source['pell'] = ['eligible' => '', 'maximum' => '', 'minimum' => '',
            'iasg' => '', 'cfh' => '', 'version' => '1'];
        $g->f->isir->receive($source);
        $g->f->decide('reviewed', 'reviewed');
    }

    private function entry(string $kind = 'payment', ?string $parent = null, int $amount = 10000): array
    {
        $id = EntityId::generate()->value;
        return ['id' => $id, 'kind' => $kind, 'parent_id' => $parent,
            'occurred_on' => $kind === 'payment' ? '2026-08-15' : '2026-12-20', 'amount_minor' => $amount,
            'source_reference' => 'FICTIONAL.PRIVATE.IDENTITY.' . $id,
            'evidence_reference' => 'FICTIONAL.PRIVATE.SETTLED.CASH',
            'cod_reference' => 'FICTIONAL.PRIVATE.ACCEPTED.COD',
            'voided' => false, 'void_reason' => null, 'replaces_id' => null];
    }

    private function input(array $entries = [], bool $pending = false): array
    {
        return ['kind' => 'reconcile_pell', 'entries' => $entries, 'pending' => $pending,
            'pending_reference' => $pending ? 'FICTIONAL.PRIVATE.PENDING' : null,
            'reference' => 'FICTIONAL.PRIVATE.COMPLETE.TERM.EVIDENCE', 'qualified' => true];
    }

    private function reject(callable $action, string $type = \InvalidArgumentException::class): void
    {
        try {
            $action();
        } catch (\Throwable $error) {
            self::assertInstanceOf($type, $error);
            return;
        }
        self::fail('Unsupported payment evidence was accepted.');
    }

    private function confirm(PellReconciliationFixture $g, array $input, array $review, int $version = 2): array
    {
        return $g->f->service->confirm(
            $g->prior,
            $version,
            $g->f->sap->sap->aid->student,
            $input,
            'Fictional qualified review.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
    }

    public function testCompletedEvidenceProducesAnExactNetWithoutChangingOriginalFactsOrPostingMoney(): void
    {
        $g = $this->fixture(coordinated: true);
        $s = $g->f->sap->sap->aid->g->sis;
        $before = $g->f->service->show($g->prior)['definition'];
        $events = $s->sql->rows('sis_history_events');
        $money = [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')];
        $payment = $this->entry();
        $returned = $this->entry('return', $payment['id'], 4000);
        $g->f->save($g->prior, 2, $this->input([$payment, $returned]));
        $view = $g->f->service->show($g->prior);
        self::assertTrue(PellPaymentReconciliation::sameCalculation($before, $view['definition']));
        self::assertEquals(
            ['gross_minor' => 10000, 'returned_minor' => 4000, 'net_minor' => 6000,
            'status' => 'follow_up', 'currency' => 'USD'],
            $view['definition']['pell_review']['payment_reconciliation']['result']
        );
        self::assertSame($events, array_slice($s->sql->rows('sis_history_events'), 0, count($events)));
        self::assertSame($money, [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')]);
        self::assertTrue($g->f->service->yearWorklist($g->f->sap->sap->aid->student, 2026)['coordinated_current']);
        $returned2 = $this->entry('return', $payment['id'], 6000);
        $g->f->save($g->prior, 3, $this->input([$payment, $returned, $returned2], true));
        self::assertSame('follow_up', $g->f->service->show($g->prior)['summary']['pell_payment_status']);
        $g->f->save($g->prior, 4, $this->input([$payment, $returned, $returned2]));
        self::assertSame('net_zero', $g->f->service->show($g->prior)['summary']['pell_payment_status']);
        self::assertSame('follow_up', $g->f->service->show($g->prior, version: 3)['summary']['pell_payment_status']);
    }

    public function testMalformedDuplicateUnmatchedAndUncompletedEvidenceCannotEnterHistory(): void
    {
        $g = $this->fixture();
        $payment = $this->entry();
        $returned = $this->entry('return', $payment['id']);
        $duplicate = array_replace($payment, ['id' => EntityId::generate()->value]);
        $inputs = [
            $this->input([$payment, array_replace($duplicate, [
                'source_reference' => $payment['source_reference'] . ' ',
            ])]),
            $this->input([$payment, $duplicate]), $this->input([$payment, $payment]),
            $this->input([$returned]),
            $this->input([array_replace($returned, ['parent_id' => null])]),
            $this->input(array_fill(0, 21, $payment)),
            $this->input([$payment, $returned, $this->entry('return', $payment['id'], 1)]),
            $this->input([$payment, array_replace($returned, ['amount_minor' => 10001])]),
            $this->input([$payment, array_replace($returned, ['occurred_on' => '2026-08-14'])]),
            $this->input([array_replace($payment, ['occurred_on' => '2026-12-22'])]),
            $this->input([array_replace($payment, ['occurred_on' => '2026-06-30'])]),
            $this->input([array_replace($payment, ['cod_reference' => ''])]),
            $this->input([array_replace($payment, ['evidence_reference' => ''])]),
            $this->input([array_replace($payment, ['amount_minor' => 0])]),
            $this->input([array_replace($payment, ['voided' => true, 'void_reason' => 'Fictional born void.'])]),
            array_replace($this->input(), ['pending' => true]),
            array_replace($this->input(), ['qualified' => false]),
            array_diff_key($this->input(), ['entries' => true]),
        ];
        $s = $g->f->sap->sap->aid->g->sis;
        $events = $s->sql->rows('sis_history_events');
        foreach ($inputs as $input) {
            $this->reject(fn() => $g->f->save($g->prior, 2, $input));
        }
        self::assertSame($events, $s->sql->rows('sis_history_events'));
    }

    public function testCorrectionsRetainTheOriginalObservationAndRequireLinkedReplacement(): void
    {
        $g = $this->fixture();
        $payment = $this->entry();
        $g->f->save($g->prior, 2, $this->input([$payment]));
        $this->reject(fn() => $g->f->save($g->prior, 3, $this->input()));
        $this->reject(fn() =>
            $g->f->save($g->prior, 3, $this->input([array_replace($payment, ['amount_minor' => 9000])])));
        $replacement = array_replace($this->entry(amount: 9000), ['replaces_id' => $payment['id']]);
        $void = array_replace($payment, [
            'voided' => true, 'void_reason' => 'Fictional evidence transcription correction.',
        ]);
        $g->f->save($g->prior, 3, $this->input([$void, $replacement]));
        $fact = $g->f->service->show($g->prior)['definition']['pell_review']['payment_reconciliation'];
        self::assertCount(2, $fact['entries']);
        self::assertSame(9000, $fact['result']['net_minor']);
        self::assertSame('2026-12-21', array_column($fact['entries'], null, 'id')[$payment['id']]['voided_on']);
        $this->reject(fn() => $g->f->save($g->prior, 4, $this->input([$payment, $replacement])));
        $this->reject(fn() => $g->f->save($g->prior, 4, $this->input([
            array_replace($void, ['void_reason' => 'Overwritten reason.']), $replacement,
        ])));
        self::assertSame(10000, $g->f->service->show($g->prior, version: 3)['definition']
            ['pell_review']['payment_reconciliation']['result']['net_minor']);
    }

    public function testOwnerSummaryAndStaffFinancialDutiesProtectAllDetailedExternalEvidence(): void
    {
        $g = $this->fixture();
        $context = $g->f->service->paymentContext($g->prior);
        self::assertCount(20, array_unique($context['entry_ids']));
        $g->f->save($g->prior, 2, $this->input([$this->entry()]));
        $s = $g->f->sap->sap->aid->g->sis;
        $staff = $s->access->actor;
        $g->f->sap->sap->aid->asOwner();
        $owner = $g->f->service->show($g->prior, 'owner');
        self::assertSame('follow_up', $owner['summary']['pell_payment_status']);
        foreach (['PRIVATE', 'entries', 'net_minor', 'gross_minor', 'cod_reference', 'basis'] as $private) {
            self::assertStringNotContainsString($private, json_encode($owner, JSON_THROW_ON_ERROR));
        }
        $this->reject(fn() => $g->f->service->paymentContext($g->prior), AccessDeniedException::class);
        $g->f->sap->sap->aid->asStaff();
        $permission = new EntityId($s->sql->one('sis_access_permissions', ['name' => 'sis:finance:read'])['id']);
        $g->f->sap->sap->aid->g->roles->assign(GrantKind::UserPermission, $staff, $permission, false);
        self::assertArrayNotHasKey(
            'payment_reconciliation',
            $g->f->service->show($g->prior)['definition']['pell_review']
        );
        $this->reject(fn() => $g->f->save($g->prior, 3, $this->input()), AccessDeniedException::class);
    }

    public function testNewSourceRollsBackButAcceptedRetriesSurviveSourceChangesAndVoid(): void
    {
        $g = $this->fixture();
        $input = $this->input();
        $student = $g->f->sap->sap->aid->student;
        $review = $g->f->service->review($g->prior, 2, $student, $input, 'Fictional qualified review.');
        $g->f->service = $g->f->make(new class ($g, $this) implements AuditTrail {
            public function __construct(
                private PellReconciliationFixture $g,
                private PellPaymentReconciliationTest $test
            ) {
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action === 'aid_eligibility.recorded') {
                    $this->test->update($this->g, 3);
                }
            }
        });
        $s = $g->f->sap->sap->aid->g->sis;
        $events = $s->sql->rows('sis_history_events');
        $this->reject(fn() => $this->confirm($g, $input, $review), ConcurrentModificationException::class);
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        $g->f->service = $g->f->make();
        $saved = $this->confirm($g, $input, $review);
        $g->f->save($g->prior, 3, ['kind' => 'void', 'owner_message' => 'Fictional withdrawal.']);
        $this->update($g, 3);
        $s->clock->time = $s->clock->time->modify('+2 days');
        self::assertSame($saved, $this->confirm($g, $input, $review));
        $this->reject(fn() => $g->f->service->paymentContext($g->prior));
    }

    public function testFinalFinancialDutyRevocationAndAuditFailureRollBackAndAcceptedRetryChecksCurrentDuties(): void
    {
        $g = $this->fixture();
        $s = $g->f->sap->sap->aid->g->sis;
        $permission = new EntityId($s->sql->one('sis_access_permissions', ['name' => 'sis:aid:costs:assign'])['id']);
        $g->f->service = $g->f->make(new class ($g, $permission) implements AuditTrail {
            public function __construct(private PellReconciliationFixture $g, private EntityId $permission)
            {
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action === 'aid_eligibility.recorded') {
                    $this->g->f->sap->sap->aid->g->roles->assign(
                        GrantKind::UserPermission,
                        $actor,
                        $this->permission,
                        false
                    );
                }
            }
        });
        $events = $s->sql->rows('sis_history_events');
        $this->reject(fn() => $g->f->save($g->prior, 2, $this->input()), AccessDeniedException::class);
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        $g->f->service = $g->f->make(new class implements AuditTrail {
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action === 'aid_eligibility.recorded') {
                    throw new \RuntimeException('Fictional unavailable mandatory audit.');
                }
            }
        });
        $this->reject(fn() => $g->f->save($g->prior, 2, $this->input()), \RuntimeException::class);
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        $g->f->service = $g->f->make();
        $student = $g->f->sap->sap->aid->student;
        $review = $g->f->service->review($g->prior, 2, $student, $this->input(), 'Fictional qualified review.');
        $this->confirm($g, $this->input(), $review);
        $g->f->sap->sap->aid->g->roles->assign(GrantKind::UserPermission, $s->access->actor, $permission, false);
        $this->reject(fn() => $this->confirm($g, $this->input(), $review), AccessDeniedException::class);
    }

    public function testFreshEligibilityReviewRequiresExplicitRemovalAndRetainsTheReconciliationInHistory(): void
    {
        require_once dirname(__DIR__) . '/Support/PellReconciliationFixture.php';
        $g = new PellReconciliationFixture();
        $id = new EntityId($g->f->save(input: $g->current())['id']);
        $this->update($g);
        $g->f->save($id, 1, ['kind' => 'recalculate_pell', 'source_id' => $g->f->source->value, 'qualified' => true]);
        $g->f->save($id, 2, $this->input());
        $positive = IsirFixture::source(3);
        $positive['pell'] = ['eligible' => 'Y', 'maximum' => '1', 'minimum' => '',
            'iasg' => '', 'cfh' => '', 'version' => '1'];
        $g->f->isir->receive($positive);
        $g->f->decide('reviewed', 'reviewed');
        $input = $g->current();
        $this->reject(fn() => $g->f->save($id, 3, $input));
        $input['remove_payment_reconciliation'] = true;
        $g->f->save($id, 3, $input);
        self::assertNull($g->f->service->show($id)['definition']['pell_review']['payment_reconciliation']);
        self::assertSame('net_zero', $g->f->service->show($id, version: 3)['summary']['pell_payment_status']);
    }

    public function testPositiveCasesAreRejectedAndRecalculationClearsOnlyTheCurrentReconciliation(): void
    {
        require_once dirname(__DIR__) . '/Support/PellReconciliationFixture.php';
        $g = new PellReconciliationFixture();
        $this->reject(fn() => $g->f->save($g->prior, 1, $this->input()));
        $this->update($g);
        $recalculate = ['kind' => 'recalculate_pell', 'source_id' => $g->f->source->value, 'qualified' => true];
        $g->f->save($g->prior, 1, $recalculate);
        $g->f->save($g->prior, 2, $this->input());
        $this->reject(fn() => $g->f->save($g->prior, 3, $g->priorInput));
        $g->f->save($g->prior, 3, $recalculate);
        self::assertNull($g->f->service->show($g->prior)['definition']['pell_review']['payment_reconciliation']);
        self::assertSame('net_zero', $g->f->service->show($g->prior, version: 3)['summary']['pell_payment_status']);
    }
}
