<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\Service\PellFederalFence;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\PellOriginationRejectionFixture;

final class PellOriginationRejectionTest extends TestCase
{
    private array $fixtures = [];

    private function fixture(string $level = 'pell_award', bool $priorRelease = false): PellOriginationRejectionFixture
    {
        require_once dirname(__DIR__) . '/Support/PellOriginationRejectionFixture.php';
        $f = new PellOriginationRejectionFixture($level, $priorRelease);
        $this->fixtures[] = $f;
        return $f;
    }

    protected function tearDown(): void
    {
        foreach ($this->fixtures as $f) {
            $f->exchange->close();
        }
    }

    private function refuses(callable $work, string $type = \InvalidArgumentException::class): void
    {
        try {
            $work();
        } catch (\Throwable $error) {
            self::assertInstanceOf($type, $error);
            return;
        }
        self::fail('An invalid rejected-origination decision succeeded.');
    }

    public static function levels(): array
    {
        return array_map(static fn(string $level): array => [$level], ['document', 'reporting_school',
            'attended_school', 'student', 'pell_award']);
    }

    #[DataProvider('levels')]
    public function testActualHierarchicalRejectionCanBeResolvedWithoutMoneyOrErasingTheResponse(string $level): void
    {
        $f = $this->fixture($level);
        $e = $f->exchange;
        $student = new EntityId($e->f->award['student_id']);
        $e->f->grant('sis:person:ssn:read', false);
        $before = array_map($e->f->sis->sql->rows(...), ['sis_pell_awards', 'sis_account_entries', 'sis_journals']);
        $original = $e->f->ledger->load($f->file)['state']['responses'];
        $unpaid = $e->f->pell->service->verifyExchangeUnpaid($student, 2026, 1);
        self::assertTrue($e->f->pell->service->show($student, 2026)['federal_blocked']);
        $r = $f->review();
        self::assertSame($level, $r['proposal']['action']['preview']['level']);
        self::assertArrayNotHasKey('basis', $r['proposal']['action']);
        $saved = $f->confirm($r);
        self::assertSame($saved, $f->confirm($r));
        $state = $e->f->ledger->load($f->file)['state'];
        self::assertSame($original, $state['responses']);
        self::assertSame(
            \Domain\Finance\ValueObject\LedgerSchema::hash($unpaid),
            \Domain\Finance\ValueObject\LedgerSchema::hash($state['rejection_resolutions'][0]['basis']['unpaid'])
        );
        self::assertSame('resolved_rejection', $state['status']);
        self::assertTrue($e->service->show($f->file)['rejection_resolution_current']);
        self::assertFalse($e->f->pell->service->show($student, 2026)['federal_blocked']);
        self::assertSame($before, array_map($e->f->sis->sql->rows(...), ['sis_pell_awards', 'sis_account_entries',
            'sis_journals']));
        $this->refuses(fn() => $f->review());
    }

    public function testFreshAuthorizedCorrectionAndPreparationUsesANewDocumentId(): void
    {
        $f = $this->fixture();
        $e = $f->exchange;
        $original = $e->files->read($f->file);
        $f->confirm($f->review());
        $e->f->pell->save(2, $e->f->pell->input(10000));
        $e->f->sis->clock->time = $e->f->sis->clock->time->modify('+1 second');
        $new = $e->prepare(version: 3);
        self::assertNotSame($f->file->value, $new['id']);
        self::assertNotSame($original->externalId, $e->files->read(new EntityId($new['id']))->externalId);
        self::assertSame($original->bytes(), $e->files->read($f->file)->bytes());
        self::assertTrue($e->service->show($f->file)['rejection_resolution_current']);
        self::assertCount(2, $e->f->sis->sql->rows('sis_federal_exchanges'));
        $this->refuses(fn() => $e->action($f->file, 5, ['kind' => 'handoff', 'qualified' => true]));
    }

    private function snapshot(PellOriginationRejectionFixture $f): array
    {
        return array_map($f->exchange->f->sis->sql->rows(...), ['sis_history_events', 'sis_history_streams',
            'sis_history_operations', 'sis_pell_awards', 'sis_federal_exchanges', 'sis_account_entries',
            'sis_journals', 'sis_access_user_permissions']);
    }

    public function testMissingQualificationsAndKnownExternalCashCannotReleaseTheFence(): void
    {
        $f = $this->fixture();
        foreach (\Domain\Aid\ValueObject\PellOriginationRejectionRules::FLAGS as $flag) {
            $this->refuses(fn() => $f->review(array_replace($f->input(), [$flag => false])));
        }
        $p = $f->exchange->f->pell;
        $paid = $p->eligibilityInput;
        $paid['pell_review']['payment_review']['current_paid_minor'] = 10000;
        $p->f->save($p->caseId, 1, $paid);
        $p->f->save($p->caseId, 2, $p->eligibilityInput);
        $before = $this->snapshot($f);
        $this->refuses(fn() => $f->review());
        self::assertSame($before, $this->snapshot($f));
    }

    public static function unsafeOutcomes(): array
    {
        return [['matched'], ['corrected'], ['received'], ['duplicate'], ['contradictory']];
    }

    #[DataProvider('unsafeOutcomes')]
    public function testAcceptanceCorrectionsReceiptsDuplicatesAndConflictsCannotReleaseRejection(string $mode): void
    {
        $f = $this->fixture();
        if ($mode === 'contradictory') {
            $f->respond($f->exchange->response($f->file));
            $before = $this->snapshot($f);
            $this->refuses(fn() => $f->review());
            self::assertSame($before, $this->snapshot($f));
            return;
        }
        $state = $f->exchange->f->ledger->load($f->file)['state'];
        $result = &$state['responses'][0]['result'];
        if ($mode === 'duplicate') {
            $result['document_status'] = 'D';
        } elseif ($mode === 'received') {
            $state['responses'] = [];
        } else {
            foreach ($result['records'] as &$record) {
                $record['code'] = $record['kind'] === 'pell_award' && $mode === 'corrected' ? 'C' : 'A';
            }
        }
        $this->refuses(fn() => \Domain\Aid\ValueObject\PellOriginationRejectionRules::rejection($state));
    }

    public function testLaterActualEvidenceReactivatesTheFenceAndAnIdenticalReceiptRemainsHistorical(): void
    {
        $f = $this->fixture();
        $r = $f->review();
        $saved = $f->confirm($r);
        $f->respond($f->exchange->response($f->file));
        $view = $f->exchange->service->show($f->file);
        self::assertFalse($view['rejection_resolution_current']);
        self::assertSame('review_required', $view['status']);
        $parent = $f->exchange->f->pell->ledger->load(new EntityId($f->exchange->f->award['id']));
        $fence = new PellFederalFence($f->exchange->f->ledger);
        self::assertTrue($fence->blocked($parent));
        self::assertTrue($fence->hasExceptions($parent));
        self::assertSame($saved, $f->confirm($r));
        $this->refuses(fn() => $f->review());
    }

    public function testExactReceiptSurvivesExpiryDisabledSetupAndAnAmendmentButRequiresCurrentResolutionDuty(): void
    {
        $f = $this->fixture();
        $r = $f->review();
        $saved = $f->confirm($r);
        $f->exchange->f->pell->save(2, $f->exchange->f->pell->input(10000));
        $f->exchange->f->pell->institution->settings = [];
        $f->exchange->f->sis->clock->time = $f->exchange->f->sis->clock->time->modify('+2 days');
        $before = $this->snapshot($f);
        self::assertSame($saved, $f->confirm($r));
        self::assertSame($before, $this->snapshot($f));
        $f->exchange->f->grant('sis:aid:exchange:resolve', false);
        $this->refuses(fn() => $f->confirm($r), AccessDeniedException::class);
    }

    public function testCompetingReviewedResolutionsCannotAppendTwoDecisions(): void
    {
        $f = $this->fixture();
        $first = $f->review();
        $second = $f->review();
        $f->confirm($first);
        $before = $this->snapshot($f);
        $this->refuses(fn() => $f->confirm($second), ConcurrentModificationException::class);
        self::assertSame($before, $this->snapshot($f));
    }

    public static function auditFailures(): array
    {
        return [['audit'], ['duty'], ['source'], ['response']];
    }

    #[DataProvider('auditFailures')]
    public function testFinalAuditAuthoritySourceAndResponseRacesRollbackTheDecision(string $mode): void
    {
        $f = $this->fixture();
        $audit = new class ($f, $mode) implements \Domain\Audit\Repository\AuditTrail {
            public function __construct(private PellOriginationRejectionFixture $f, private string $mode)
            {
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action !== 'federal_exchange.action_recorded') {
                    return;
                }
                if ($this->mode === 'audit') {
                    throw new \RuntimeException('Fictional required audit failure.');
                }
                $e = $this->f->exchange;
                if ($this->mode === 'duty') {
                    $e->f->grant('sis:aid:exchange:resolve', false);
                } elseif ($this->mode === 'source') {
                    $e->f->pell->f->save($e->f->pell->caseId, 1, $e->f->pell->eligibilityInput);
                } else {
                    $service = $e->service;
                    $e->service = $e->make();
                    try {
                        $this->f->respond($e->response($this->f->file));
                    } finally {
                        $e->service = $service;
                    }
                }
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        $f->exchange->service = $f->exchange->make($audit);
        $r = $f->review();
        $before = $this->snapshot($f);
        $this->refuses(fn() => $f->confirm($r), $mode === 'audit' ? \RuntimeException::class :
            ($mode === 'duty' ? AccessDeniedException::class : ConcurrentModificationException::class));
        self::assertSame($before, $this->snapshot($f));
    }


    public function testConsistentLaterRejectionCanReceiveANewAttributedResolution(): void
    {
        $f = $this->fixture();
        $f->confirm($f->review());
        $bytes = str_replace(
            '</CommonRecord>',
            '<!-- fictional second genuine response --></CommonRecord>',
            $f->rejection('pell_award')
        );
        $f->respond($bytes);
        self::assertFalse($f->exchange->service->show($f->file)['rejection_resolution_current']);
        $f->confirm($f->review(), 6);
        $state = $f->exchange->f->ledger->load($f->file)['state'];
        self::assertCount(2, $state['rejection_resolutions']);
        self::assertCount(2, $state['responses']);
        self::assertTrue($f->exchange->service->show($f->file)['rejection_resolution_current']);
    }

    public function testGenuineRejectionAfterAnEarlierCustodyReleaseCanBeResolvedWhileBothFactsRemain(): void
    {
        $f = $this->fixture(priorRelease: true);
        $before = $f->exchange->f->ledger->load($f->file)['state'];
        self::assertNotNull($before['release']);
        self::assertSame('review_required', $before['status']);
        $f->confirm($f->review(), 5);
        $state = $f->exchange->f->ledger->load($f->file)['state'];
        self::assertSame($before['release'], $state['release']);
        self::assertSame($before['responses'], $state['responses']);
        self::assertTrue($f->exchange->service->show($f->file)['rejection_resolution_current']);
    }

    public function testPrivateResolutionValidationKeepsEvidenceAndReasonsOutOfExceptionArguments(): void
    {
        $f = $this->fixture();
        $input = $f->input();
        $input['reference'] = str_repeat('FICTIONAL.PRIVATE.REJECTION.SENTINEL', 10);
        $previous = ini_set('zend.exception_ignore_args', '0');
        try {
            try {
                $f->exchange->service->review($f->file, 4, $input, 'FICTIONAL.PRIVATE.REJECTION.REASON.SENTINEL');
                self::fail('Oversized private evidence was accepted.');
            } catch (\InvalidArgumentException $error) {
                self::assertStringNotContainsString('FICTIONAL.PRIVATE.REJECTION', (string) $error);
            }
        } finally {
            ini_set('zend.exception_ignore_args', $previous);
        }
    }

    public function testLedgerRejectsAForgedPredecessorEventEvenWhenItsVersionAndStateHashMatch(): void
    {
        $f = $this->fixture();
        $f->confirm($f->review());
        $e = $f->exchange;
        $root = $e->f->ledger->load($f->file);
        $a = array_intersect_key($root['state']['rejection_resolutions'][0], array_flip([
            ...\Domain\Aid\ValueObject\PellOriginationRejectionRules::INPUT, 'basis', 'preview']));
        $a['basis']['rejected'] = \Domain\Aid\Service\PellFederalReportChain::position($root);
        $a['basis']['rejected']['event_id'] = EntityId::generate()->value;
        $before = $this->snapshot($f);
        $operation = EntityId::generate();
        $this->refuses(fn() => $e->f->ledger->record(
            $f->file,
            $a,
            5,
            str_repeat('a', 64),
            str_repeat('b', 64),
            new \Domain\Shared\EventSourcing\EventContext(
                $e->f->sis->access->actor,
                $e->f->sis->clock->now(),
                $operation,
                reason: 'Fictional forged predecessor test.'
            )
        ));
        self::assertSame($before, $this->snapshot($f));
    }

    public function testActualDocumentRejectionWithDuplicateEdit003NeverReleasesTheOriginalFence(): void
    {
        $f = $this->fixture('duplicate');
        $state = $f->exchange->f->ledger->load($f->file)['state'];
        self::assertSame('R', $state['responses'][0]['result']['document_status']);
        self::assertSame(['003'], $state['responses'][0]['result']['document_edits']);
        $view = $f->exchange->service->show($f->file);
        self::assertNull($view['rejection_level']);
        self::assertStringNotContainsString('FICTIONAL.PRIVATE.DUPLICATE.DOCUMENT', json_encode($view));
        $before = $this->snapshot($f);
        $this->refuses(fn() => $f->review());
        self::assertSame($before, $this->snapshot($f));
    }
}
