<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Access\Enum\GrantKind;
use PHPUnit\Framework\TestCase;
use Tests\Support\PellReconciliationFixture;

final class PellReconciliationTest extends TestCase
{
    private function fixture(int $credits = 12000): PellReconciliationFixture
    {
        require_once dirname(__DIR__) . '/Support/PellReconciliationFixture.php';
        return new PellReconciliationFixture($credits);
    }

    private function reject(callable $action, string $type = \InvalidArgumentException::class): void
    {
        try {
            $action();
        } catch (\Throwable $e) {
            self::assertInstanceOf($type, $e);
            return;
        }
        self::fail('An invalid reconciliation succeeded.');
    }

    public function testChangedIntensityUsesThePriorProtectedBasisAndDoesNotMoveMoney(): void
    {
        $g = $this->fixture();
        $f = $g->f;
        $s = $f->sap->sap->aid->g->sis;
        $before = $s->sql->rows('sis_history_events');
        $money = [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')];
        $id = new EntityId($f->save(input: $g->current())['id']);
        $review = $f->service->show($id)['definition']['pell_review']['payment_review'];
        self::assertSame(277313, $review['result']['additional_minor']);
        self::assertSame(0, $review['result']['rounding_chain_periods']);
        self::assertSame(1, $review['result']['rounding_resets']);
        self::assertSame(100, $review['prior_reviews'][0]['intensity_percent']);
        self::assertSame($before, array_slice($s->sql->rows('sis_history_events'), 0, count($before)));
        self::assertSame($money, [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')]);
    }

    public function testDifferentScheduledAwardsUsePercentagesInsteadOfSubtractingPriorDollars(): void
    {
        $g = $this->fixture();
        $input = $g->current();
        $input['pell_review']['cost_review']['costs']['tuition'] = 100000;
        $id = new EntityId($g->f->save(input: $input)['id']);
        $r = $g->f->service->show($id)['definition']['pell_review']['payment_review'];
        self::assertSame(112500, $r['result']['additional_minor']);
        self::assertSame('150000', $r['result']['sequence_remaining_numerator']);
        self::assertSame('739500', $r['prior_reviews'][0]['scheduled_numerator']);
    }

    public function testUnchangedBasesContinueRoundingAndSettledReductionResetsWithoutCatchup(): void
    {
        $g = $this->fixture(9000);
        $f = $g->f;
        $id = new EntityId($f->save(input: $g->current(277313))['id']);
        $r = $f->service->show($id)['definition']['pell_review']['payment_review'];
        self::assertSame(277312, $r['result']['additional_minor']);
        self::assertSame(1, $r['result']['rounding_chain_periods']);
        $f->save($id, 1, $g->current(100000));
        $r = $f->service->show($id)['definition']['pell_review']['payment_review'];
        self::assertSame(277313, $r['result']['additional_minor']);
        self::assertSame(0, $r['result']['rounding_chain_periods']);
        self::assertSame(100000, $r['result']['prior_observed_minor']);
    }

    public function testPriorVoidInvalidatesNewAcceptanceButPreservesOriginalResultAndAcceptedRetry(): void
    {
        $g = $this->fixture();
        $f = $g->f;
        $input = $g->current();
        $student = $f->sap->sap->aid->student;
        $review = $f->service->review(null, 0, $student, $input, 'Fictional source-linked reconciliation.');
        $id = new EntityId($review['proposal']['id']);
        $confirm = fn() => $f->service->confirm(
            $id,
            0,
            $student,
            $input,
            'Fictional source-linked reconciliation.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
        $saved = $confirm();
        $original = $f->service->show($id)['definition'];
        $f->save($g->prior, 1, ['kind' => 'void', 'owner_message' => 'Mistaken prior review withdrawn.']);
        self::assertFalse($f->service->show($id)['sources_current']);
        self::assertSame($original, $f->service->show($id)['definition']);
        $this->reject(fn() => $f->save($id, 1, $input), ConcurrentModificationException::class);
        $s = $f->sap->sap->aid->g->sis;
        $s->clock->time = $s->clock->time->modify('+2 hours');
        self::assertSame($saved, $confirm());
    }

    public function testDuplicateSelfForgedOrOverpaidPriorSourcesCannotCreateAReview(): void
    {
        $g = $this->fixture();
        $f = $g->f;
        $s = $f->sap->sap->aid->g->sis;
        $before = $s->sql->rows('sis_history_events');
        foreach (['duplicate', 'self', 'forged', 'overpaid', 'empty_reference'] as $bad) {
            $input = $g->current();
            $rows = &$input['pell_review']['payment_review']['prior_reviews'];
            match ($bad) {
                'duplicate' => $rows[] = $rows[0],
                'self' => $rows[0]['id'] = \Domain\Aid\Service\EligibilityLedger::id(
                    $f->sap->sap->pursuit,
                    2026, $f->sap->next
                )->value,
                'forged' => $rows[0]['term_numerator'] = '99999999',
                'overpaid' => $rows[0]['paid_minor'] = 369751,
                'empty_reference' => $rows[0]['reference'] = '',
            };
            unset($rows);
            $this->reject(fn() => $f->save(input: $input));
        }
        self::assertSame($before, $s->sql->rows('sis_history_events'));
    }

    public function testChangedISIRRequiresAnExplicitPriorAwardYearRecalculation(): void
    {
        $g = $this->fixture();
        $f = $g->f;
        $original = $f->service->show($g->prior)['definition'];
        $source = \Tests\Support\IsirFixture::source(2);
        $source['sai'] = 1000;
        $source['pell'] = ['eligible' => 'Y', 'maximum' => '', 'minimum' => '',
            'iasg' => '', 'cfh' => '', 'version' => '1'];
        $f->isir->receive($source);
        $f->decide('reviewed', 'reviewed');
        $this->reject(fn() => $f->save(input: $g->current()));
        self::assertSame($original, $f->service->show($g->prior)['definition']);
    }

    public function testPriorChoicesAreMinimizedAndCurrentFinanceAuthorityIsIndependent(): void
    {
        $g = $this->fixture();
        $f = $g->f;
        $student = $f->sap->sap->aid->student;
        $choices = $f->service->choices($student, 'prior_terms', 2026);
        self::assertSame($g->prior->value, $choices['items'][0]['id']);
        foreach (['paid_minor', 'source_hash', 'scheduled_numerator', 'PRIVATE'] as $private) {
            self::assertStringNotContainsString($private, json_encode($choices, JSON_THROW_ON_ERROR));
        }
        $id = new EntityId($f->save(input: $g->current())['id']);
        $s = $f->sap->sap->aid->g->sis;
        $permission = $s->sql->one('sis_access_permissions', ['name' => 'sis:finance:read']);
        $f->sap->sap->aid->g->roles->assign(
            GrantKind::UserPermission,
            $s->access->actor,
            new EntityId($permission['id']),
            false
        );
        $this->reject(fn() => $f->service->choices($student, 'prior_terms', 2026), AccessDeniedException::class);
        self::assertArrayNotHasKey('payment_review', $f->service->show($id)['definition']['pell_review']);
        $f->sap->sap->aid->asOwner();
        $owner = $f->service->show($id, 'owner');
        self::assertSame(['additional_minor' => 277313, 'currency' => 'USD'], $owner['pell_payment']);
        foreach (['prior_reviews', 'source_hash', 'paid_minor', 'PRIVATE'] as $private) {
            self::assertStringNotContainsString($private, json_encode($owner, JSON_THROW_ON_ERROR));
        }
    }

    public function testPriorChangeAtFinalAuditRollsBackBothDecisions(): void
    {
        $g = $this->fixture();
        $f = $g->f;
        $s = $f->sap->sap->aid->g->sis;
        $f->service = $f->make(new class ($g) implements \Domain\Audit\Repository\AuditTrail {
            public function __construct(private PellReconciliationFixture $fixture)
            {
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action === 'aid_eligibility.recorded' && $subject->value !== $this->fixture->prior->value) {
                    $this->fixture->f->save($this->fixture->prior, 1, [
                        'kind' => 'void', 'owner_message' => 'Fictional concurrent prior correction.',
                    ]);
                }
            }
        });
        $before = $s->sql->rows('sis_history_events');
        $this->reject(fn() => $f->save(input: $g->current()), ConcurrentModificationException::class);
        self::assertSame($before, $s->sql->rows('sis_history_events'));
        self::assertSame(1, $f->ledger->load($g->prior)['version']);
    }

    public function testRevokedReadAuthorityAfterMetadataAuditCannotReturnPriorChoices(): void
    {
        $g = $this->fixture();
        $f = $g->f;
        $f->service = $f->make(new class ($g) implements \Domain\Audit\Repository\AuditTrail {
            public function __construct(private PellReconciliationFixture $fixture)
            {
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action === 'aid_eligibility.prior_choices_read') {
                    $g = $this->fixture->f->sap->sap->aid->g;
                    $permission = $g->sis->sql->one('sis_access_permissions', ['name' => 'sis:aid:costs:read']);
                    $g->roles->assign(GrantKind::UserPermission, $actor, new EntityId($permission['id']), false);
                }
            }
        });
        $this->reject(
            fn() => $f->service->choices($f->sap->sap->aid->student, 'prior_terms', 2026),
            AccessDeniedException::class
        );
    }
}
