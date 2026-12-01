<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\ValueObject\PellRecalculation;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\IsirFixture;
use Tests\Support\PellReconciliationFixture;

final class PellRecalculationTest extends TestCase
{
    private function fixture(): PellReconciliationFixture
    {
        require_once dirname(__DIR__) . '/Support/PellReconciliationFixture.php';
        return new PellReconciliationFixture();
    }

    private static function update(PellReconciliationFixture $g, int $number = 2): void
    {
        $source = IsirFixture::source($number);
        $source['sai'] = 1000;
        $source['pell'] = ['eligible' => 'Y', 'maximum' => '', 'minimum' => '',
            'iasg' => '', 'cfh' => '', 'version' => '1'];
        $g->f->isir->receive($source);
        $g->f->decide('reviewed', 'reviewed');
    }

    private static function input(PellReconciliationFixture $g): array
    {
        return ['kind' => 'recalculate_pell', 'source_id' => $g->f->source->value, 'qualified' => true];
    }

    private function reject(callable $action, string $type = \InvalidArgumentException::class): void
    {
        try {
            $action();
        } catch (\Throwable $e) {
            self::assertInstanceOf($type, $e);
            return;
        }
        self::fail('An invalid Pell recalculation succeeded.');
    }

    public function testPastTermRecalculationPreservesActualEligibilitySAPCostsAndOriginalProtectedRows(): void
    {
        $g = $this->fixture();
        $f = $g->f;
        $s = $f->sap->sap->aid->g->sis;
        $original = $f->service->show($g->prior)['definition'];
        self::update($g);
        $events = $s->sql->rows('sis_history_events');
        $money = [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')];
        $f->save($g->prior, 1, self::input($g));
        $view = $f->service->show($g->prior);
        $after = $view['definition'];
        foreach (['sources', 'reviewed_on', 'findings', 'qualified', 'owner_message', 'period', 'program'] as $key) {
            self::assertSame($original[$key], $after[$key]);
        }
        foreach (['findings', 'cost_review', 'leu_milli', 'outcome'] as $key) {
            self::assertSame($original['pell_review'][$key], $after['pell_review'][$key]);
        }
        self::assertSame(639500, $after['pell_review']['scheduled_review']['result']['scheduled_display_minor']);
        self::assertSame(319750, $after['pell_review']['term_review']['result']['term_display_minor']);
        self::assertSame('2026-12-21', $view['summary']['pell_recalculated_on']);
        self::assertSame(2, $after['pell_review']['recalculation']['isir']['number']);
        self::assertFalse($view['sources_current']);
        self::assertSame($original, $f->service->show($g->prior, version: 1)['definition']);
        self::assertSame($events, array_slice($s->sql->rows('sis_history_events'), 0, count($events)));
        self::assertSame($money, [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')]);
    }

    public function testRecalculatedPriorCanBeLinkedOnlyAtItsNewVersionAndAfterSettlingExcessPayments(): void
    {
        $g = $this->fixture();
        self::update($g);
        $g->f->save($g->prior, 1, self::input($g));
        $input = $g->current();
        $this->reject(fn() => $g->f->save(input: $input), ConcurrentModificationException::class);
        $input['pell_review']['payment_review']['prior_reviews'][0]['version'] = 2;
        $this->reject(fn() => $g->f->save(input: $input));
        $input['pell_review']['payment_review']['prior_reviews'][0]['paid_minor'] = 319750;
        $id = new EntityId($g->f->save(input: $input)['id']);
        $payment = $g->f->service->show($id)['definition']['pell_review']['payment_review'];
        self::assertSame('639500', $payment['prior_reviews'][0]['scheduled_numerator']);
        self::assertSame(239813, $payment['result']['additional_minor']);
    }

    public function testPaymentCeilingIsRemovedAndRepeatedRecalculationsVoidAndAcceptedRetryPreserveHistory(): void
    {
        $g = $this->fixture();
        $f = $g->f;
        $id = new EntityId($f->save(input: $g->current())['id']);
        $original = $f->service->show($id)['definition'];
        self::update($g);
        $input = self::input($g);
        $student = $f->sap->sap->aid->student;
        $r = $f->service->review($id, 1, $student, $input, 'Fictional annual-input recalculation.');
        $confirm = fn() => $f->service->confirm(
            $id,
            1,
            $student,
            $input,
            'Fictional annual-input recalculation.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        $saved = $confirm();
        $first = $f->service->show($id)['definition'];
        self::assertNull($first['pell_review']['payment_review']);
        self::assertSame($original, $f->service->show($id, version: 1)['definition']);
        $f->save($id, 2, $input);
        self::assertSame(2, $f->service->show($id)['definition']['pell_review']['recalculation']['basis']['version']);
        $f->save($id, 3, ['kind' => 'void', 'owner_message' => 'Fictional mistaken case withdrawn.']);
        $s = $f->sap->sap->aid->g->sis;
        $s->clock->time = $s->clock->time->modify('+2 days');
        self::assertSame($saved, $confirm());
        self::assertSame($first, $f->service->show($id, version: 2)['definition']);
        self::assertSame(4, $f->ledger->load($id)['version']);
    }

    public function testUnqualifiedExtraFieldsVoidOrUnreviewedISIRCannotRecalculate(): void
    {
        $g = $this->fixture();
        $f = $g->f;
        $s = $f->sap->sap->aid->g->sis;
        $before = $s->sql->rows('sis_history_events');
        $this->reject(fn() => $f->save($g->prior, 1, array_replace(self::input($g), ['qualified' => false])));
        $this->reject(fn() => $f->save($g->prior, 1, self::input($g) + ['reviewed_on' => '2026-12-01']));
        $this->reject(fn() => $f->save($g->prior, 1, self::input($g) + ['findings' => []]));
        $f->isir->receive(IsirFixture::source(2));
        $afterIntake = $s->sql->rows('sis_history_events');
        $this->reject(fn() => $f->save($g->prior, 1, self::input($g)));
        self::assertSame($afterIntake, $s->sql->rows('sis_history_events'));
        self::assertSame($before, array_slice($afterIntake, 0, count($before)));
        $f->save($g->prior, 1, ['kind' => 'void', 'owner_message' => 'Fictional mistaken original.']);
        $this->reject(fn() => $f->save($g->prior, 2, self::input($g)));
    }

    public function testReplayRejectsForgedBasisAndChangesToRetainedEligibilityEvidence(): void
    {
        $g = $this->fixture();
        self::update($g);
        $before = $g->f->ledger->load($g->prior);
        $g->f->save($g->prior, 1, self::input($g));
        $after = $g->f->service->show($g->prior)['definition'];
        foreach (['source', 'version', 'event', 'date', 'cost', 'sap'] as $bad) {
            $forged = $after;
            match ($bad) {
                'source' => $forged['pell_review']['recalculation']['basis']['source_hash'] = str_repeat('a', 64),
                'version' => $forged['pell_review']['recalculation']['basis']['version'] = 2,
                'event' => $forged['pell_review']['recalculation']['basis']['event_id'] = EntityId::generate()->value,
                'date' => $forged['reviewed_on'] = '2026-12-21',
                'cost' => $forged['pell_review']['cost_review']['reference'] = 'FABRICATED.COST',
                'sap' => $forged['sources']['sap']['version'] = 4,
            };
            $this->reject(fn() => PellRecalculation::transition($before['definition'], $forged, $before['history'][0]));
        }
    }

    public function testOwnerAndNonFinancialStaffCannotReadPrivateRecalculationEvidence(): void
    {
        $g = $this->fixture();
        self::update($g);
        $f = $g->f;
        $f->save($g->prior, 1, self::input($g));
        $f->sap->sap->aid->asOwner();
        $owner = $f->service->show($g->prior, 'owner');
        self::assertSame('2026-12-21', $owner['summary']['pell_recalculated_on']);
        self::assertSame(['scheduled_display_minor' => 639500, 'currency' => 'USD'], $owner['pell_scheduled']);
        $privateFields = ['calculation_source', 'basis', 'source_hash', 'FICTIONAL.PRIVATE', 'recalculation', 'sai'];
        foreach ($privateFields as $private) {
            self::assertStringNotContainsString($private, json_encode($owner, JSON_THROW_ON_ERROR));
        }
        $this->reject(fn() => $f->save($g->prior, 2, self::input($g)), AccessDeniedException::class);
        $f->sap->sap->aid->asStaff();
        $s = $f->sap->sap->aid->g->sis;
        $permission = $s->sql->one('sis_access_permissions', ['name' => 'sis:finance:read']);
        $f->sap->sap->aid->g->roles->assign(
            GrantKind::UserPermission,
            $s->access->actor,
            new EntityId($permission['id']),
            false
        );
        self::assertArrayNotHasKey('recalculation', $f->service->show($g->prior)['definition']['pell_review']);
        $this->reject(fn() => $f->save($g->prior, 2, self::input($g)), AccessDeniedException::class);
    }

    public function testFinalISIRChangeRollsBackTheRecalculationAndConcurrentSourceChange(): void
    {
        $g = $this->fixture();
        self::update($g);
        $f = $g->f;
        $f->service = $f->make(new class ($g) implements AuditTrail {
            public function __construct(private PellReconciliationFixture $fixture)
            {
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action === 'aid_eligibility.recorded') {
                    $source = IsirFixture::source(3);
                    $source['sai'] = 1000;
                    $source['pell'] = ['eligible' => 'Y', 'maximum' => '', 'minimum' => '',
                        'iasg' => '', 'cfh' => '', 'version' => '1'];
                    $this->fixture->f->isir->receive($source);
                    $this->fixture->f->decide('reviewed', 'reviewed');
                }
            }
        });
        $s = $f->sap->sap->aid->g->sis;
        $before = $s->sql->rows('sis_history_events');
        $this->reject(fn() => $f->save($g->prior, 1, self::input($g)), ConcurrentModificationException::class);
        self::assertSame($before, $s->sql->rows('sis_history_events'));
        self::assertSame(1, $f->ledger->load($g->prior)['version']);
    }

    public function testFinalFinancialDutyRevocationRollsBackTheCaseAndAcceptedRetriesRequireCurrentDuties(): void
    {
        $g = $this->fixture();
        self::update($g);
        $f = $g->f;
        $s = $f->sap->sap->aid->g->sis;
        $permission = new EntityId($s->sql->one('sis_access_permissions', ['name' => 'sis:aid:costs:assign'])['id']);
        $f->service = $f->make(new class ($g, $permission) implements AuditTrail {
            public function __construct(private PellReconciliationFixture $fixture, private EntityId $permission)
            {
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action === 'aid_eligibility.recorded') {
                    $this->fixture->f->sap->sap->aid->g->roles->assign(
                        GrantKind::UserPermission,
                        $actor,
                        $this->permission,
                        false
                    );
                }
            }
        });
        $before = $s->sql->rows('sis_history_events');
        $this->reject(fn() => $f->save($g->prior, 1, self::input($g)), AccessDeniedException::class);
        self::assertSame($before, $s->sql->rows('sis_history_events'));
        $f->service = $f->make();
        $student = $f->sap->sap->aid->student;
        $input = self::input($g);
        $r = $f->service->review($g->prior, 1, $student, $input, 'Fictional recalculation.');
        $confirm = fn() => $f->service->confirm(
            $g->prior,
            1,
            $student,
            $input,
            'Fictional recalculation.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        $confirm();
        $f->sap->sap->aid->g->roles->assign(GrantKind::UserPermission, $s->access->actor, $permission, false);
        $this->reject($confirm, AccessDeniedException::class);
    }
}
