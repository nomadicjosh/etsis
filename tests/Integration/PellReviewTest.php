<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\ValueObject\PellReview;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\EligibilityFixture;

final class PellReviewTest extends TestCase
{
    private function fixture(): EligibilityFixture
    {
        require_once dirname(__DIR__) . '/Support/EligibilityFixture.php';
        return new EligibilityFixture();
    }

    private function input(EligibilityFixture $fixture): array
    {
        $input = $fixture->input();
        $findings = [];
        foreach (PellReview::CHECKS as $code) {
            $findings[$code] = [
                'status' => 'satisfied', 'reviewed_on' => '2026-12-21', 'reference' => 'FICTIONAL.PRIVATE.' . $code,
            ];
        }
        $input['pell_review'] = [
            'findings' => $findings, 'leu_milli' => 599999, 'outcome' => 'clear', 'qualified' => true,
            'cost_review' => null,
            'payment_review' => null, 'term_review' => null, 'scheduled_review' => null,
        ];
        return $input;
    }

    private function reject(callable $action): void
    {
        try {
            $action();
        } catch (\InvalidArgumentException) {
            self::assertTrue(true);
            return;
        }
        self::fail('An invalid Pell review was accepted.');
    }

    public function testExactPercentageAndLifetimeBoundaryNeverRoundAwayEligibility(): void
    {
        self::assertSame(599999, PellReview::percentage('599.999'));
        self::assertSame(600000, PellReview::percentage('600'));
        self::assertSame(100, PellReview::percentage('0.1'));
        foreach (['599.9999', '-1', '6e2', '600%', ' 1', '00.1', '10000'] as $bad) {
            $this->reject(fn() => PellReview::percentage($bad));
        }
        $f = $this->fixture();
        $input = $this->input($f);
        $input['pell_review']['leu_milli'] = 600000;
        $this->reject(fn() => $f->save(input: $input));
        $input['pell_review']['findings']['pell_lifetime']['status'] = 'documented_exception';
        $this->reject(fn() => $f->save(input: $input));
        $input['pell_review']['findings']['pell_lifetime']['status'] = 'not_satisfied';
        $this->reject(fn() => $f->save(input: $input));
        $input['pell_review']['outcome'] = 'follow_up';
        $id = new EntityId($f->save(input: $input)['id']);
        self::assertContains('pell_lifetime', $f->service->show($id)['pell_blockers']);
        $f->save($id, 1, $this->input($f));
        self::assertSame('clear', $f->service->show($id)['summary']['pell_outcome']);
        self::assertSame(600000, $f->service->show($id, version: 1)['definition']['pell_review']['leu_milli']);
    }

    public function testGeneralAndPellFindingsAndActualQualifiedEvidenceAreIndependentGates(): void
    {
        $f = $this->fixture();
        foreach (['general', 'finding', 'future', 'qualified', 'missing', 'unknown_leu'] as $bad) {
            $input = $this->input($f);
            switch ($bad) {
                case 'general':
                    $input['outcome'] = 'follow_up';
                    break;
                case 'finding':
                    $input['pell_review']['findings']['pell_costs']['status'] = 'not_satisfied';
                    break;
                case 'future':
                    $input['pell_review']['findings']['pell_isir']['reviewed_on'] = '2027-01-01';
                    break;
                case 'qualified':
                    $input['pell_review']['qualified'] = false;
                    break;
                case 'missing':
                    unset($input['pell_review']['findings']['pell_coordination']);
                    break;
                case 'unknown_leu':
                    $input['pell_review']['leu_milli'] = null;
                    break;
            }
            $this->reject(fn() => $f->save(input: $input));
        }
        $input = $this->input($f);
        $input['pell_review']['findings']['pell_lifetime'] = [
            'status' => 'unknown', 'reviewed_on' => null, 'reference' => null,
        ];
        $input['pell_review']['leu_milli'] = null;
        $input['pell_review']['outcome'] = 'follow_up';
        self::assertSame(1, $f->save(input: $input)['version']);
    }

    public function testRemovalVoidAndOwnerHistoryPreserveOriginalFactsWithoutPrivateEvidenceOrMoney(): void
    {
        $f = $this->fixture();
        $s = $f->sap->sap->aid->g->sis;
        $money = [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')];
        $id = new EntityId($f->save(input: $this->input($f))['id']);
        $original = $f->service->show($id)['definition'];
        $this->reject(fn() => $f->save($id, 1));
        $remove = $f->input();
        $remove['remove_pell'] = true;
        $f->save($id, 1, $remove);
        self::assertNull($f->service->show($id)['summary']['pell_outcome']);
        self::assertSame($original, $f->service->show($id, version: 1)['definition']);
        $f->save($id, 2, $this->input($f));
        $f->save($id, 3, ['kind' => 'void', 'owner_message' => 'Review withdrawn. Contact aid staff.']);
        $voided = $f->service->show($id);
        self::assertTrue($voided['summary']['voided']);
        self::assertSame($original['pell_review'], $voided['definition']['pell_review']);
        $f->sap->sap->aid->asOwner();
        $owner = $f->service->show($id, 'owner', 1);
        self::assertSame('clear', $owner['summary']['pell_outcome']);
        $json = json_encode($owner, JSON_THROW_ON_ERROR);
        foreach (['PRIVATE', 'leu_milli', 'findings', 'pell_blockers', 'qualified', 'source_hash'] as $private) {
            self::assertStringNotContainsString($private, $json);
        }
        self::assertSame($money, [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')]);
    }

    public function testChangedSourcesAndAlteredProofCannotAcceptAndOriginalRetrySurvivesRemoval(): void
    {
        $f = $this->fixture();
        $input = $this->input($f);
        $student = $f->sap->sap->aid->student;
        $reason = 'Fictional Pell evidence.';
        $r = $f->service->review(null, 0, $student, $input, $reason);
        $id = new EntityId($r['proposal']['id']);
        $confirm = fn(array $draft) => $f->service->confirm(
            $id,
            0,
            $student,
            $draft,
            $reason,
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        $changed = $input;
        $changed['pell_review']['leu_milli'] = 100000;
        try {
            $confirm($changed);
            self::fail('A changed Pell proposal was accepted.');
        } catch (ConcurrentModificationException | \InvalidArgumentException) {
            self::assertNull($f->ledger->load($id));
        }
        $saved = $confirm($input);
        $remove = $f->input();
        $remove['remove_pell'] = true;
        $f->save($id, 1, $remove);
        $f->sap->sap->aid->g->sis->clock->time = $f->sap->sap->aid->g->sis->clock->time->modify('+2 hours');
        self::assertSame($saved, $confirm($input));
        $f->isir->receive(\Tests\Support\IsirFixture::source(2));
        self::assertFalse($f->service->show($id)['sources_current']);
        $this->reject(fn() => $f->save($id, 2, $input));
        self::assertSame(599999, $f->service->show($id, version: 1)['definition']['pell_review']['leu_milli']);
    }

    public function testEarlierGeneralOnlyEventBytesRemainUnchangedAfterPellReview(): void
    {
        $f = $this->fixture();
        $s = $f->sap->sap->aid->g->sis;
        $proposal = $f->service->review(null, 0, $f->sap->sap->aid->student, $f->input(), 'Fictional original.');
        $p = $proposal['proposal'];
        $old = $p['definition'];
        unset($old['pell_review']);
        $id = new EntityId($p['id']);
        $s->transactions->run(fn() => $f->ledger->record(
            $id,
            $old,
            0,
            $p['basis_hash'],
            $p['input_hash'],
            new \Domain\Shared\EventSourcing\EventContext(
                $s->access->actor,
                $s->clock->now(),
                EntityId::generate(),
                reason: 'Fictional original.'
            )
        ));
        $events = $s->sql->rows('sis_history_events');
        $original = $f->service->show($id);
        self::assertNull($original['summary']['pell_outcome']);
        self::assertArrayNotHasKey('pell_review', $original['definition']);
        $f->save($id, 1, $this->input($f));
        self::assertSame($original['definition'], $f->service->show($id, version: 1)['definition']);
        self::assertSame($events, array_slice($s->sql->rows('sis_history_events'), 0, count($events)));
    }

    public function testPellAuditFailureAndFinalSourceChangeRollBackEventAndHeader(): void
    {
        foreach ([false, true] as $changeSource) {
            $f = $this->fixture();
            $s = $f->sap->sap->aid->g->sis;
            $audit = new class ($s, $f->sap->next, $changeSource) implements \Domain\Audit\Repository\AuditTrail {
                public function __construct(
                    private \SisFixture $s,
                    private EntityId $period,
                    private bool $changeSource,
                ) {
                }

                public function forSubject(EntityId $subject): array
                {
                    return [];
                }

                public function record(EntityId $actor, string $action, EntityId $subject): void
                {
                    if ($action !== 'aid_eligibility.recorded') {
                        return;
                    }
                    if (!$this->changeSource) {
                        throw new \RuntimeException('Fictional required audit failure.');
                    }
                    $this->s->sql->update('sis_terms', ['ends_on' => '2027-05-21'], ['id' => $this->period->value]);
                }
            };
            $f->service = $f->make($audit);
            $before = $s->sql->rows('sis_history_events');
            try {
                $f->save(input: $this->input($f));
                self::fail('A Pell review survived a failed acceptance fence.');
            } catch (\RuntimeException | \InvalidArgumentException | ConcurrentModificationException) {
                self::assertSame($before, $s->sql->rows('sis_history_events'));
                self::assertSame([], $s->sql->rows('sis_aid_eligibility'));
            }
        }
    }
}
