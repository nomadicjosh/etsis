<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Access\Enum\GrantKind;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\IsirFixture;
use Tests\Support\PellReconciliationFixture;

final class PellYearRecalculationTest extends TestCase
{
    private function fixture(bool $incomplete = false): PellReconciliationFixture
    {
        require_once dirname(__DIR__) . '/Support/PellReconciliationFixture.php';
        $g = new PellReconciliationFixture();
        $input = $g->current();
        if ($incomplete) {
            $input['pell_review']['term_review'] = $input['pell_review']['payment_review'] = null;
        }
        $g->f->save(input: $input);
        $this->update($g);
        return $g;
    }

    public function update(PellReconciliationFixture $g, int $number = 2): void
    {
        $source = IsirFixture::source($number);
        $source['sai'] = 1000;
        $source['pell'] = ['eligible' => 'Y', 'maximum' => '', 'minimum' => '',
            'iasg' => '', 'cfh' => '', 'version' => '1'];
        $g->f->isir->receive($source);
        $g->f->decide('reviewed', 'reviewed');
    }

    private function input(PellReconciliationFixture $g): array
    {
        $worklist = $g->f->service->yearWorklist($g->f->sap->sap->aid->student, 2026);
        return ['year' => 2026, 'source_id' => $g->f->source->value, 'anchor_id' => $worklist['anchor_id'],
            'inventory_hash' => $worklist['inventory_hash'], 'reference' => 'FICTIONAL.PRIVATE.ALL.PERIODS',
            'complete_qualified' => true, 'qualified' => true];
    }

    private function proposal(PellReconciliationFixture $g, ?array $input = null): array
    {
        $input ??= $this->input($g);
        return $g->f->service->reviewYear($g->f->sap->sap->aid->student, $input, 'Fictional complete year review.');
    }

    private function confirm(PellReconciliationFixture $g, array $r, ?array $input = null): array
    {
        return $g->f->service->confirmYear(
            $g->f->sap->sap->aid->student,
            $input ?? $r['proposal']['input'],
            'Fictional complete year review.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
    }

    private function reject(callable $action, string $type = \InvalidArgumentException::class): void
    {
        try {
            $action();
        } catch (\Throwable $error) {
            self::assertInstanceOf($type, $error);
            return;
        }
        self::fail('An invalid year review succeeded.');
    }

    public function testEveryRecordedTermIsRecalculatedAtomicallyWithOriginalFactsAndMoneyPreserved(): void
    {
        $g = $this->fixture();
        $f = $g->f;
        $student = $f->sap->sap->aid->student;
        $s = $f->sap->sap->aid->g->sis;
        $list = $f->service->yearWorklist($student, 2026);
        self::assertNull($list['issue']);
        self::assertCount(2, $list['items']);
        $originals = [];
        foreach ($list['items'] as $row) {
            self::assertSame('included', $row['status']);
            $originals[$row['id']] = $f->service->show(new EntityId($row['id']))['definition'];
        }
        $events = $s->sql->rows('sis_history_events');
        $money = [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')];
        $r = $this->proposal($g);
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        $saved = $this->confirm($g, $r);
        self::assertCount(2, $saved['items']);
        $manifests = [];
        foreach ($saved['items'] as $item) {
            $id = new EntityId($item['id']);
            $d = $f->service->show($id)['definition'];
            foreach (['sources', 'findings', 'reviewed_on', 'owner_message'] as $key) {
                self::assertSame($originals[$id->value][$key], $d[$key]);
            }
            self::assertSame(639500, $d['pell_review']['scheduled_review']['result']['scheduled_display_minor']);
            self::assertNull($d['pell_review']['payment_review']);
            self::assertSame($originals[$id->value], $f->service->show($id, version: 1)['definition']);
            $manifests[] = $d['pell_review']['recalculation']['year_review'];
        }
        self::assertSame($manifests[0], $manifests[1]);
        self::assertSame($r['operation_id'], $manifests[0]['operation_id']);
        self::assertCount(2, $manifests[0]['inventory']);
        self::assertSame($events, array_slice($s->sql->rows('sis_history_events'), 0, count($events)));
        self::assertSame($money, [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')]);
        self::assertTrue($f->service->yearWorklist($student, 2026)['coordinated_current']);
        $this->update($g, 3);
        self::assertFalse($f->service->yearWorklist($student, 2026)['coordinated_current']);
    }

    public function testMissingCompletenessQualificationsReferencesAndClientSelectedSubsetsCannotProceed(): void
    {
        $g = $this->fixture();
        $input = $this->input($g);
        $s = $g->f->sap->sap->aid->g->sis;
        $events = $s->sql->rows('sis_history_events');
        foreach (
            [['complete_qualified' => false], ['qualified' => false], ['reference' => ''],
            ['case_ids' => [$g->prior->value]], ['year' => 2027]] as $bad
        ) {
            $this->reject(fn() => $this->proposal($g, array_replace($input, $bad)));
        }
        self::assertSame($events, $s->sql->rows('sis_history_events'));
    }

    public function testAnIncompletePellCaseBlocksTheWholeYearInsteadOfBeingSilentlyOmitted(): void
    {
        $g = $this->fixture(incomplete: true);
        $list = $g->f->service->yearWorklist($g->f->sap->sap->aid->student, 2026);
        self::assertNotNull($list['issue']);
        self::assertContains('blocked', array_column($list['items'], 'status'));
        $input = $this->input($g);
        $input['anchor_id'] = $g->prior->value;
        $this->reject(fn() => $this->proposal($g, $input));
        self::assertSame(1, $g->f->ledger->load($g->prior)['version']);
    }

    public function testChangesToExcludedCasesAlsoInvalidateTheCompleteInventory(): void
    {
        $g = $this->fixture();
        $f = $g->f;
        $s = $f->sap->sap->aid->g->sis;
        $period = EntityId::generate();
        $s->sql->insert('sis_terms', array_replace($s->sql->one('sis_terms', ['id' => $f->sap->next->value]), [
            'id' => $period->value, 'code' => 'FICT.NO.PELL', 'starts_on' => '2027-02-01',
            'ends_on' => '2027-03-01', 'add_drop_ends_on' => '2027-02-10',
        ]));
        $general = array_replace($f->input(), ['period_id' => $period->value]);
        $excluded = new EntityId($f->save(input: $general)['id']);
        $input = $this->input($g);
        $list = $f->service->yearWorklist($f->sap->sap->aid->student, 2026);
        self::assertContains('excluded_no_pell', array_column($list['items'], 'status'));
        $general['owner_message'] = 'Fictional revised general review message.';
        $f->save($excluded, 1, $general);
        $this->reject(fn() => $this->proposal($g, $input), ConcurrentModificationException::class);
        $r = $this->proposal($g);
        $manifest = $r['proposal']['items'][0]['definition']['pell_review']['recalculation']['year_review'];
        self::assertCount(3, $manifest['inventory']);
        self::assertCount(2, $this->confirm($g, $r)['items']);
        self::assertSame(2, $f->ledger->load($excluded)['version']);
    }

    public function testOriginalBatchRetrySurvivesVoidSourceChangesAndExpiryWithoutRepeatingAnyTerm(): void
    {
        $g = $this->fixture();
        $r = $this->proposal($g);
        $saved = $this->confirm($g, $r);
        $g->f->save($g->prior, 2, ['kind' => 'void', 'owner_message' => 'Fictional withdrawn original case.']);
        $this->update($g, 3);
        $s = $g->f->sap->sap->aid->g->sis;
        $s->clock->time = $s->clock->time->modify('+2 days');
        $events = $s->sql->rows('sis_history_events');
        self::assertSame($saved, $this->confirm($g, $r));
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        $this->reject(
            fn() => $this->confirm($g, $r, array_replace($r['proposal']['input'], ['reference' => 'ALTERED'])),
            AccessDeniedException::class
        );
        $permission = $s->sql->one('sis_access_permissions', ['name' => 'sis:aid:costs:assign']);
        $g->f->sap->sap->aid->g->roles->assign(
            GrantKind::UserPermission,
            $s->access->actor,
            new EntityId($permission['id']),
            false
        );
        $this->reject(fn() => $this->confirm($g, $r), AccessDeniedException::class);
    }

    private function hook(PellReconciliationFixture $g, \Closure $effect): void
    {
        $g->f->service = $g->f->make(new class ($effect) implements AuditTrail {
            public function __construct(private \Closure $effect)
            {
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                ($this->effect)($actor, $action, $subject);
            }
        });
    }

    public function testFinalCaseChangeRollsBackEveryCoordinatedTermAndTheConcurrentChange(): void
    {
        $g = $this->fixture();
        $r = $this->proposal($g);
        $this->hook($g, function (EntityId $actor, string $action) use ($g): void {
            if ($action === 'aid_eligibility.year_recalculated') {
                $g->f->save($g->prior, 2, ['kind' => 'void', 'owner_message' => 'Fictional concurrent case change.']);
            }
        });
        $s = $g->f->sap->sap->aid->g->sis;
        $events = $s->sql->rows('sis_history_events');
        $this->reject(fn() => $this->confirm($g, $r), ConcurrentModificationException::class);
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        self::assertSame(1, $g->f->ledger->load($g->prior)['version']);
    }

    public function testFinalISIRChangeRollsBackAllTermsAndItsSourceObservation(): void
    {
        $g = $this->fixture();
        $r = $this->proposal($g);
        $this->hook($g, function (EntityId $actor, string $action) use ($g): void {
            if ($action === 'aid_eligibility.year_recalculated') {
                $this->update($g, 3);
            }
        });
        $s = $g->f->sap->sap->aid->g->sis;
        $events = $s->sql->rows('sis_history_events');
        $this->reject(fn() => $this->confirm($g, $r), ConcurrentModificationException::class);
        self::assertSame($events, $s->sql->rows('sis_history_events'));
    }

    public function testFinalDutyRevocationCannotPartiallyAcceptTheYear(): void
    {
        $g = $this->fixture();
        $r = $this->proposal($g);
        $s = $g->f->sap->sap->aid->g->sis;
        $permission = new EntityId($s->sql->one('sis_access_permissions', ['name' => 'sis:finance:read'])['id']);
        $this->hook($g, function (EntityId $actor, string $action) use ($g, $permission): void {
            if ($action === 'aid_eligibility.year_recalculated') {
                $g->f->sap->sap->aid->g->roles->assign(GrantKind::UserPermission, $actor, $permission, false);
            }
        });
        $events = $s->sql->rows('sis_history_events');
        $this->reject(fn() => $this->confirm($g, $r), AccessDeniedException::class);
        self::assertSame($events, $s->sql->rows('sis_history_events'));
    }

    public function testWorklistRechecksFinancialReadAuthorityAfterAuditAndOwnersCannotAccessIt(): void
    {
        $g = $this->fixture();
        $student = $g->f->sap->sap->aid->student;
        $s = $g->f->sap->sap->aid->g->sis;
        $permission = new EntityId($s->sql->one('sis_access_permissions', ['name' => 'sis:finance:read'])['id']);
        $this->hook($g, function (EntityId $actor, string $action) use ($g, $permission): void {
            if ($action === 'aid_eligibility.year_worklist_read') {
                $g->f->sap->sap->aid->g->roles->assign(GrantKind::UserPermission, $actor, $permission, false);
            }
        });
        $this->reject(fn() => $g->f->service->yearWorklist($student, 2026), AccessDeniedException::class);
        $g->f->sap->sap->aid->asOwner();
        $this->reject(fn() => $g->f->service->yearWorklist($student, 2026), AccessDeniedException::class);
    }

    public function testOverLimitInventoryStopsBeforePartialReplayOrAnyWrite(): void
    {
        $g = $this->fixture();
        $s = $g->f->sap->sap->aid->g->sis;
        $row = $s->sql->one('sis_aid_eligibility', ['id' => $g->prior->value]);
        for ($i = 0; $i < 19; ++$i) {
            // Deliberately invalid fictional routing exercises the pre-replay inventory bound.
            $s->sql->insert('sis_aid_eligibility', array_replace($row, ['id' => EntityId::generate()->value,
                'period_id' => EntityId::generate()->value]));
        }
        $events = $s->sql->rows('sis_history_events');
        $this->reject(fn() => $g->f->service->yearWorklist($g->f->sap->sap->aid->student, 2026));
        self::assertSame($events, $s->sql->rows('sis_history_events'));
    }

    public function testGroupedOwnerResultsDoNotRevealThePrivateInventoryOrOtherCaseSources(): void
    {
        $g = $this->fixture();
        $saved = $this->confirm($g, $this->proposal($g));
        $g->f->sap->sap->aid->asOwner();
        foreach ($saved['items'] as $item) {
            $owner = $g->f->service->show(new EntityId($item['id']), 'owner');
            self::assertSame(['scheduled_display_minor' => 639500, 'currency' => 'USD'], $owner['pell_scheduled']);
            self::assertArrayNotHasKey('pell_payment', $owner);
            $json = json_encode($owner, JSON_THROW_ON_ERROR);
            $privateFields = ['PRIVATE', 'year_review', 'case_ids', 'inventory', 'calculation_source', 'source_hash'];
            foreach ($privateFields as $private) {
                self::assertStringNotContainsString($private, $json);
            }
        }
    }
}
