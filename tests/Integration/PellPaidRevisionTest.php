<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ValidationException;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\ValueObject\EntityId;
use Domain\Finance\ValueObject\LedgerSchema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\PellPaidRevisionFixture;

final class PellPaidRevisionTest extends TestCase
{
    private function fixture(): PellPaidRevisionFixture
    {
        require_once dirname(__DIR__) . '/Support/PellPaidRevisionFixture.php';
        return new PellPaidRevisionFixture();
    }

    private function snapshot(PellPaidRevisionFixture $f): array
    {
        $s = $f->posting->p->f->sap->sap->aid->g->sis;
        $tables = ['sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_pell_awards',
            'sis_account_entries', 'sis_account_balances', 'sis_account_entry_heads', 'sis_journals',
            'sis_access_user_permissions'];
        return array_combine($tables, array_map($s->sql->rows(...), $tables));
    }

    private function refuses(callable $work, string $class = \InvalidArgumentException::class): void
    {
        try {
            $work();
        } catch (\Throwable $error) {
            self::assertInstanceOf($class, $error);
            return;
        }
        self::fail('An unqualified paid-award revision succeeded.');
    }

    private static function revoke(PellPaidRevisionFixture $f, string $duty): void
    {
        $a = $f->posting->p->f->sap->sap->aid;
        $s = $a->g->sis;
        $row = $s->sql->one('sis_access_permissions', ['name' => $duty]);
        $a->g->roles->assign(
            \Domain\Access\Enum\GrantKind::UserPermission,
            $s->access->actor,
            new EntityId($row['id']),
            false
        );
    }

    private function audit(callable $run): AuditTrail
    {
        return new class ($run) implements AuditTrail {
            public function __construct(private mixed $run)
            {
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                ($this->run)($action);
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
    }

    public static function outcomes(): array
    {
        return ['decrease' => [false, 319750], 'zero' => [true, 0]];
    }

    #[DataProvider('outcomes')]
    public function testActualRevisedCalculationPreservesFundedApprovalAndMoney(bool $zero, int $target): void
    {
        require_once dirname(__DIR__) . '/Support/PellPaidRevisionFixture.php';
        $f = new PellPaidRevisionFixture($zero);
        $p = $f->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $before = $p->p->ledger->load($p->award);
        $tables = ['sis_account_entries', 'sis_journals', 'sis_account_balances'];
        $money = array_map($s->sql->rows(...), $tables);
        $c = $f->context();
        self::assertSame($target, $c['preview']['target_minor']);
        self::assertSame(350000, $c['preview']['net_minor']);
        $input = $f->input($c);
        $review = $f->review($input, $c['version']);
        self::assertArrayNotHasKey('basis', $review['proposal']);
        self::assertArrayNotHasKey('definition', $review['proposal']);
        $saved = $f->confirm($review, $input, $c['version']);
        self::assertSame($saved, $f->confirm($review, $input, $c['version']));
        $after = $p->p->ledger->load($p->award);
        self::assertSame($before['definition']['financial_actions'], $after['definition']['financial_actions']);
        self::assertSame($before['definition']['periods'], $after['definition']['periods']);
        self::assertSame($before['definition']['total_minor'], $after['definition']['total_minor']);
        self::assertSame($target, $after['definition']['paid_revision']['preview']['target_minor']);
        self::assertSame($money, array_map($s->sql->rows(...), $tables));
        $owner = $p->p->service->show($p->student, 2026, 'owner');
        self::assertSame('paid_revision_pending', $owner['summary']['status']);
        self::assertSame($target, $owner['summary']['revision_target_minor']);
        self::assertSame(0, $owner['summary']['reserved_minor']);
        self::assertStringNotContainsString('source_hash', json_encode($owner, JSON_THROW_ON_ERROR));
        $staff = $p->p->service->show($p->student, 2026);
        self::assertArrayNotHasKey('basis', $staff['definition']['paid_revision']);
        self::assertFalse($f->context()['revision_needed']);
        $this->expectException(ConcurrentModificationException::class);
        $p->save(1000);
    }

    public function testARealIncreasedCalculationSupersedesTheDecisionWithoutGrantingFreshMoney(): void
    {
        $f = $this->fixture();
        $c = $f->context();
        $input = $f->input($c);
        $first = $f->confirm($f->review($input, $c['version']), $input, $c['version']);
        $before = $f->posting->p->ledger->load($f->posting->award);
        $f->recalculate(number: 3, maximum: true);
        $c = $f->context();
        self::assertTrue($c['revision_needed']);
        self::assertSame(369750, $c['preview']['target_minor']);
        self::assertSame(19750, $c['preview']['target_above_local_net_minor']);
        $input = $f->input($c);
        $second = $f->confirm($f->review($input, $c['version']), $input, $c['version']);
        self::assertSame($first['version'] + 1, $second['version']);
        $after = $f->posting->p->ledger->load($f->posting->award);
        self::assertSame(
            $before['definition']['paid_revision']['id'],
            $after['definition']['paid_revision']['supersedes_id']
        );
        self::assertSame($before['history'], array_slice($after['history'], 0, count($before['history'])));
        self::assertSame(0, $f->posting->p->service->show($f->posting->student, 2026)['summary']['reserved_minor']);
    }

    public function testMissingCurrentCalculationCannotBeTreatedAsAZeroRevision(): void
    {
        $f = $this->fixture();
        $f->posting->p->f->isir->receive(\Tests\Support\IsirFixture::source(3));
        $before = $this->snapshot($f);
        $this->refuses($f->context(...), ConcurrentModificationException::class);
        self::assertSame($before, $this->snapshot($f));
    }

    public function testChangedSourcesRejectTheReviewedDecisionAndExpiredReceiptRetainsOriginalSources(): void
    {
        $f = $this->fixture();
        $s = $f->posting->p->f->sap->sap->aid->g->sis;
        $c = $f->context();
        $input = $f->input($c);
        $review = $f->review($input, $c['version']);
        $f->recalculate(true, 3);
        $before = $this->snapshot($f);
        $this->refuses(fn() => $f->confirm($review, $input, $c['version']), ValidationException::class);
        self::assertSame($before, $this->snapshot($f));
        $c = $f->context();
        $input = $f->input($c);
        $review = $f->review($input, $c['version']);
        $saved = $f->confirm($review, $input, $c['version']);
        $f->recalculate(number: 4, maximum: true);
        $s->clock->time = $s->clock->time->modify('+1 day');
        $f->posting->p->institution->settings = [];
        $before = $this->snapshot($f);
        self::assertSame($saved, $f->confirm($review, $input, $c['version']));
        self::assertSame($before, $this->snapshot($f));
        $bad = $input;
        $bad['reference'] = 'FICTIONAL.DIFFERENT.RECEIPT.INPUT';
        $this->refuses(fn() => $f->confirm($review, $bad, $c['version']), AccessDeniedException::class);
        self::revoke($f, 'sis:finance:post');
        $this->refuses(fn() => $f->confirm($review, $input, $c['version']), AccessDeniedException::class);
    }

    public function testCurrentIndependentDutiesAreRequiredWithoutFullSsnAccess(): void
    {
        $f = $this->fixture();
        self::revoke($f, 'sis:person:ssn:read');
        self::assertSame(319750, $f->context()['preview']['target_minor']);
        $s = $f->posting->p->f->sap->sap->aid->g->sis;
        foreach (['sis:aid:award', 'sis:finance:post', 'sis:aid:eligibility:read', 'sis:finance:read'] as $duty) {
            try {
                $s->transactions->run(function () use ($f, $duty): void {
                    self::revoke($f, $duty);
                    $this->refuses($f->context(...), AccessDeniedException::class);
                    throw new \RuntimeException('ROLLBACK.TEST.DUTY');
                });
            } catch (\RuntimeException $error) {
                self::assertSame('ROLLBACK.TEST.DUTY', $error->getMessage());
            }
        }
    }

    public function testMalformedTargetsDatesQualificationsAndForeignProofCannotAppend(): void
    {
        $f = $this->fixture();
        $c = $f->context();
        $input = $f->input($c);
        $before = $this->snapshot($f);
        foreach (['amount', 'date', 'flag', 'context', 'token', 'reference'] as $kind) {
            $bad = $input;
            if ($kind === 'amount') {
                $bad['target_minor'] = 0;
            }
            if ($kind === 'date') {
                $bad['effective_on'] = '2027-01-07';
            }
            if ($kind === 'flag') {
                $bad['financial_qualified'] = false;
            }
            if ($kind === 'context') {
                $bad['context_id'] = EntityId::generate()->value;
            }
            if ($kind === 'token') {
                $bad['source_token'] = 'FICTIONAL.FOREIGN.PROOF';
            }
            if ($kind === 'reference') {
                $bad['reference'] = "FICTIONAL.PRIVATE\0INVALID";
            }
            $this->refuses(
                fn() => $f->review($bad, $c['version']),
                in_array($kind, ['context', 'token'], true)
                    ? ValidationException::class : \InvalidArgumentException::class
            );
        }
        self::assertSame($before, $this->snapshot($f));
    }

    public function testFinalAuditFailureAndSourceOrDutyChangesRollBackTheEntireRevision(): void
    {
        $f = $this->fixture();
        $s = $f->posting->p->f->sap->sap->aid->g->sis;
        $c = $f->context();
        $input = $f->input($c);
        $review = $f->review($input, $c['version']);
        foreach (['audit', 'sources', 'duty', 'clock'] as $mode) {
            $before = $this->snapshot($f);
            $f->service = $f->make($this->audit(static function (string $action) use ($f, $s, $mode): void {
                if ($action !== 'pell_paid_revision.recorded') {
                    return;
                }
                if ($mode === 'audit') {
                    throw new \RuntimeException('FICTIONAL.REQUIRED.AUDIT.FAILURE');
                }
                if ($mode === 'sources') {
                    $f->recalculate(true, 3);
                }
                if ($mode === 'duty') {
                    self::revoke($f, 'sis:finance:post');
                }
                if ($mode === 'clock') {
                    $s->clock->time = $s->clock->time->modify('+21 minutes');
                }
            }));
            $this->refuses(
                fn() => $f->confirm($review, $input, $c['version']),
                match ($mode) {
                    'audit' => \RuntimeException::class,
                    'sources' => ValidationException::class,
                    'clock' => ConcurrentModificationException::class,
                    default => AccessDeniedException::class,
                }
            );
            self::assertSame($before, $this->snapshot($f));
            $s->clock->time = new \DateTimeImmutable('2027-01-06T20:00:00Z');
        }
        $f->service = $f->make();
        self::assertSame($c['version'] + 1, $f->confirm($review, $input, $c['version'])['version']);
    }

    public function testCurrentReadCannotReturnSuccessAfterItsRequiredAuditChangesTheAward(): void
    {
        $f = $this->fixture();
        $p = $f->posting;
        $before = $this->snapshot($f);
        $service = $p->p->make($this->audit(static function (string $action) use ($f): void {
            if ($action !== 'pell_award.read') {
                return;
            }
            $c = $f->context();
            $input = $f->input($c);
            $f->confirm($f->review($input, $c['version']), $input, $c['version']);
        }));
        $this->refuses(fn() => $service->show($p->student, 2026), ConcurrentModificationException::class);
        self::assertSame($before, $this->snapshot($f));
    }

    public function testARevisionCannotForgeItsGenuineImmediatePredecessor(): void
    {
        $f = $this->fixture();
        $p = $f->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $c = $f->context();
        $input = $f->input($c);
        $f->confirm($f->review($input, $c['version']), $input, $c['version']);
        $root = $p->p->ledger->load($p->award);
        $before = $this->snapshot($f);
        foreach (['id', 'version', 'event_id'] as $key) {
            $operation = EntityId::generate();
            $d = $root['definition'];
            $r = &$d['paid_revision'];
            $r['supersedes_id'] = $r['id'];
            $r['id'] = $operation->value;
            $r['basis']['award'] = \Domain\Aid\Service\PellAwardLedger::position($root);
            $r['basis']['award'][$key] = $key === 'version' ? 1 : EntityId::generate()->value;
            unset($r);
            $this->refuses(fn() => $p->p->ledger->record(
                $p->award,
                $d,
                'revise_paid',
                $root['version'],
                LedgerSchema::hash($d),
                LedgerSchema::hash($d),
                new \Domain\Shared\EventSourcing\EventContext(
                    $s->access->actor,
                    $s->clock->now(),
                    $operation,
                    reason: 'Fictional forged predecessor.'
                )
            ));
        }
        self::assertSame($before, $this->snapshot($f));
    }

    public function testGenuineFinancialChangesDuringRequiredReadReviewAndFinalAuditsRollBackTogether(): void
    {
        require_once dirname(__DIR__) . '/Support/PellCashProgramReturnFixture.php';
        require_once dirname(__DIR__) . '/Support/PellPaidRevisionFixture.php';
        foreach (['context', 'review', 'confirm'] as $phase) {
            $returns = new \Tests\Support\PellCashProgramReturnFixture();
            $p = $returns->bank->f->posting;
            $f = new PellPaidRevisionFixture(posted: $p);
            $c = $f->context();
            $input = $f->input($c);
            $review = $f->review($input, $c['version']);
            $before = $this->snapshot($f);
            $f->service = $f->make($this->audit(static function (string $action) use ($phase, $returns, $p): void {
                $expected = match ($phase) {
                    'context' => 'pell_paid_revision.context_read',
                    'review' => 'pell_paid_revision.reviewed',
                    'confirm' => 'pell_paid_revision.recorded',
                };
                if ($action !== $expected) {
                    return;
                }
                $input = $returns->input();
                $returns->confirm(
                    $returns->review($input),
                    $input,
                    award: $p->p->ledger->load($p->award)['version']
                );
            }));
            $this->refuses(match ($phase) {
                'context' => $f->context(...),
                'review' => fn() => $f->review($input, $c['version']),
                'confirm' => fn() => $f->confirm($review, $input, $c['version']),
            }, $phase === 'context' ? ConcurrentModificationException::class : ValidationException::class);
            self::assertSame($before, $this->snapshot($f));
        }
    }

    public function testActualReturnsRemainUsableAndDoNotManufactureAStudentDebt(): void
    {
        require_once dirname(__DIR__) . '/Support/PellCashProgramReturnFixture.php';
        require_once dirname(__DIR__) . '/Support/PellPaidRevisionFixture.php';
        $returns = new \Tests\Support\PellCashProgramReturnFixture();
        $p = $returns->bank->f->posting;
        $f = new PellPaidRevisionFixture(zero: true, posted: $p);
        $c = $f->context();
        $input = $f->input($c);
        $revisionInput = $input;
        $revisionVersion = $c['version'];
        $revisionReview = $f->review($input, $c['version']);
        $revisionReceipt = $f->confirm($revisionReview, $input, $c['version']);
        self::assertTrue($returns->bank->f->service->show($p->student, 2026)['paid_revision_pending']);
        $this->refuses($returns->bank->f->review(...), ConcurrentModificationException::class);
        $input = $returns->input();
        $review = $returns->review($input);
        $returns->confirm($review, $input, award: $p->p->ledger->load($p->award)['version']);
        $c = $f->context();
        self::assertSame([20000, 5000, 15000], array_map(
            static fn(string $k): int => $c['preview'][$k],
            ['gross_minor', 'reduced_minor', 'net_minor']
        ));
        self::assertSame(0, $c['preview']['target_minor']);
        self::assertFalse($c['revision_needed']);
        self::assertSame($revisionReceipt, $f->confirm($revisionReview, $revisionInput, $revisionVersion));
        self::assertCount(0, $p->p->f->sap->sap->aid->g->sis->sql->rows('sis_pell_overpayments'));
    }

    public function testAcceptedReceiptRechecksCurrentAuthorityAfterItsRequiredReadAudit(): void
    {
        $f = $this->fixture();
        $c = $f->context();
        $input = $f->input($c);
        $review = $f->review($input, $c['version']);
        $saved = $f->confirm($review, $input, $c['version']);
        foreach (['audit', 'duty'] as $mode) {
            $before = $this->snapshot($f);
            $f->service = $f->make($this->audit(static function (string $action) use ($f, $mode): void {
                if ($action !== 'pell_paid_revision.receipt_read') {
                    return;
                }
                if ($mode === 'audit') {
                    throw new \RuntimeException('FICTIONAL.RECEIPT.AUDIT.FAILURE');
                }
                self::revoke($f, 'sis:finance:post');
            }));
            $this->refuses(
                fn() => $f->confirm($review, $input, $c['version']),
                $mode === 'audit' ? \RuntimeException::class : AccessDeniedException::class
            );
            self::assertSame($before, $this->snapshot($f));
        }
        $f->service = $f->make();
        self::assertSame($saved, $f->confirm($review, $input, $c['version']));
    }

    public function testRevisionRetainsAndAuthenticatesGenuineAcceptedFederalPeersOnReceiptRecovery(): void
    {
        require_once dirname(__DIR__) . '/Support/PellDisbursementReportFixture.php';
        require_once dirname(__DIR__) . '/Support/PellPaidRevisionFixture.php';
        $reports = new \Tests\Support\PellDisbursementReportFixture();
        try {
            $p = $reports->posting;
            $f = new PellPaidRevisionFixture(posted: $p);
            $c = $f->context();
            $input = $f->input($c);
            $review = $f->review($input, $c['version']);
            $saved = $f->confirm($review, $input, $c['version']);
            $root = $p->p->ledger->load($p->award);
            self::assertCount(1, $root['definition']['paid_revision']['basis']['peers']);
            self::assertSame($saved, $f->confirm($review, $input, $c['version']));
            $exchange = $reports->exchange;
            $peerVersion = $exchange->f->ledger->load($reports->origin)['version'];
            $laterResponse = \Infrastructure\Aid\Cod\CodXml::document($exchange->response($reports->origin));
            $xpath = new \DOMXPath($laterResponse);
            $xpath->registerNamespace('c', \Infrastructure\Aid\Cod\CodSchemaCatalog::XML_NAMESPACE);
            $processDates = $xpath->query('//c:Response/c:ProcessDate');
            self::assertCount(1, $processDates);
            $processDates->item(0)->nodeValue = '2027-01-06';
            $responseReview = $exchange->service->reviewResponse(
                $reports->origin,
                $peerVersion,
                $laterResponse->saveXML(),
                array_replace($exchange->responseFacts(), ['received_on' => '2027-01-06',
                    'reference' => 'FICTIONAL.LATER.ACTUAL.FEDERAL.RESPONSE']),
                'Fictional later actually received original response.'
            );
            $exchange->service->confirm(
                $reports->origin,
                $peerVersion,
                $responseReview['input'],
                'Fictional later actually received original response.',
                new EntityId($responseReview['operation_id']),
                $responseReview['review_token']
            );
            self::assertSame($saved, $f->confirm($review, $input, $c['version']));
            $s = $p->p->f->sap->sap->aid->g->sis;
            $events = $s->sql->rows('sis_history_events');
            $s->sql->update(
                'sis_federal_exchanges',
                ['source_hash' => str_repeat('0', 64)],
                ['id' => $reports->origin->value]
            );
            $this->refuses(
                fn() => $f->confirm($review, $input, $c['version']),
                \Domain\Shared\EventSourcing\CorruptHistoryException::class
            );
            self::assertSame($events, $s->sql->rows('sis_history_events'));
        } finally {
            $reports->exchange->close();
        }
    }

    public function testRejectedLedgerRevisionCannotExposePrivateEvidenceInExceptionArguments(): void
    {
        $f = $this->fixture();
        $c = $f->context();
        $input = $f->input($c);
        $f->confirm($f->review($input, $c['version']), $input, $c['version']);
        $p = $f->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $root = $p->p->ledger->load($p->award);
        $d = $root['definition'];
        $d['paid_revision']['reference'] = 'FICTIONAL.PRIVATE.REVISION.TRACE.SENTINEL';
        $before = $this->snapshot($f);
        $setting = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');
        try {
            try {
                $p->p->ledger->record(
                    $p->award,
                    $d,
                    'revise_paid',
                    $root['version'],
                    LedgerSchema::hash($d),
                    LedgerSchema::hash($d),
                    new \Domain\Shared\EventSourcing\EventContext(
                        $s->access->actor,
                        $s->clock->now(),
                        EntityId::generate(),
                        reason: 'FICTIONAL.PRIVATE.REASON.TRACE.SENTINEL'
                    )
                );
                self::fail('A substituted revision was appended.');
            } catch (\InvalidArgumentException $error) {
                $trace = json_encode($error->getTrace(), JSON_THROW_ON_ERROR);
                self::assertStringNotContainsString('FICTIONAL.PRIVATE.REVISION.TRACE.SENTINEL', $trace);
                self::assertStringNotContainsString('FICTIONAL.PRIVATE.REASON.TRACE.SENTINEL', $trace);
            }
        } finally {
            ini_set('zend.exception_ignore_args', $setting);
        }
        self::assertSame($before, $this->snapshot($f));
    }
}
