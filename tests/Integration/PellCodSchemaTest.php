<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\ValueObject\FederalFile;
use Domain\Aid\ValueObject\PellWebReconciliationRules;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\PellWebCheckpointFixture;

final class PellCodSchemaTest extends TestCase
{
    private array $fixtures = [];

    protected function tearDown(): void
    {
        foreach ($this->fixtures as $f) {
            $f->close();
        }
    }

    private function fixture(): PellWebCheckpointFixture
    {
        require_once dirname(__DIR__) . '/Support/PellWebCheckpointFixture.php';
        $f = new PellWebCheckpointFixture();
        $this->fixtures[] = $f->exchange;
        return $f;
    }

    private function bytes(PellWebCheckpointFixture $f): string
    {
        return PellWebCheckpointFixture::responseFor($f->exchange, $f->origin, schemaVersion: '5.0e');
    }

    private function refuses(callable $work, string $type): void
    {
        try {
            $work();
        } catch (\Throwable $error) {
            self::assertInstanceOf($type, $error);
            return;
        }
        self::fail('An unsafe mixed-schema response was accepted.');
    }

    public function testAnActualNewSchemaWebResponseKeepsItsProtocolAndOriginalReceiptWithoutChangingOldFacts(): void
    {
        $f = $this->fixture();
        $e = $f->exchange;
        $s = $e->f->sis;
        $original = $e->files->read($f->origin);
        $events = $s->sql->rows('sis_history_events');
        $money = array_map($s->sql->rows(...), ['sis_pell_awards', 'sis_account_entries', 'sis_journals']);
        $review = $f->review($this->bytes($f));
        self::assertSame('cod-5.0e', $review['proposal']['action']['file']['protocol']);
        $saved = $f->confirm($review, 3);
        self::assertSame($saved, $f->confirm($review, 3));
        $root = $e->f->ledger->load($f->origin);
        self::assertSame('cod-5.0d', $root['state']['request']['file']['protocol']);
        self::assertSame('cod-5.0e', $root['state']['web_responses'][0]['file']['protocol']);
        $incoming = $e->files->read(new EntityId($review['input']['file_id']));
        self::assertSame('cod-5.0e', $incoming->protocol);
        self::assertSame($this->bytes($f), $incoming->bytes());
        self::assertSame($original->metadata(), $e->files->read($f->origin)->metadata());
        self::assertSame($original->bytes(), $e->files->read($f->origin)->bytes());
        $after = $s->sql->rows('sis_history_events');
        self::assertSame($events, array_slice($after, 0, count($events)));
        self::assertSame($money, array_map(
            $s->sql->rows(...),
            ['sis_pell_awards', 'sis_account_entries', 'sis_journals']
        ));
        $public = $e->service->show($f->origin);
        self::assertSame('cod-5.0e', $public['history'][0]['action']['file']['protocol']);
        foreach (['000001234', '2005-03-19', '<CommonRecord', '"sha256"', '"wire"'] as $private) {
            self::assertStringNotContainsString($private, json_encode($public, JSON_THROW_ON_ERROR));
        }
        $s->clock->time = $s->clock->time->modify('+1 day');
        self::assertSame($saved, $f->confirm($review, 3));
        $e->f->grant('sis:person:ssn:read', false);
        $this->refuses(fn() => $f->confirm($review, 3), AccessDeniedException::class);
    }

    public function testStagedArtifactMetadataMustMatchTheActualRevalidatedEnvelope(): void
    {
        $f = $this->fixture();
        $e = $f->exchange;
        $id = EntityId::generate();
        $data = (new \Infrastructure\Aid\Cod\CodPellCommonRecord())->response($f->bytes)->data();
        $e->files->retain(new FederalFile(
            $id,
            'cod-5.0e',
            'inbound',
            'CRPG27OP',
            'TG71900',
            $data['document_id'],
            $f->bytes
        ));
        $events = $e->f->sis->sql->rows('sis_history_events');
        $input = ['kind' => 'web_response', 'file_id' => $id->value, 'received_on' => '2027-01-07',
            'reference' => 'FICTIONAL.ACTUAL.SOURCE', 'source_qualified' => true, 'qualified' => true];
        $this->refuses(fn() => $e->service->review(
            $f->origin,
            3,
            $input,
            'Fictional deliberately incorrect artifact protocol.'
        ), CorruptHistoryException::class);
        self::assertSame($events, $e->f->sis->sql->rows('sis_history_events'));
    }

    public static function auditChanges(): array
    {
        return ['required audit' => ['audit'], 'current source authority' => ['duty']];
    }

    #[DataProvider('auditChanges')]
    public function testCurrentAuthorityAndMandatoryAuditStillProtectNewSchemaAcceptanceAtomically(string $mode): void
    {
        $f = $this->fixture();
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(function (EntityId $actor, string $action) use ($f, $mode): void {
            if ($action !== 'federal_exchange.action_recorded') {
                return;
            }
            if ($mode === 'audit') {
                throw new \RuntimeException('Fictional required mixed-schema audit failure.');
            }
            $f->exchange->f->grant('sis:person:ssn:read', false);
        });
        $f->exchange->service = $f->exchange->make($audit);
        $review = $f->review($this->bytes($f));
        $s = $f->exchange->f->sis;
        $tables = ['sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_federal_exchanges',
            'sis_pell_awards', 'sis_access_user_permissions', 'sis_audit'];
        $before = array_map($s->sql->rows(...), $tables);
        $this->refuses(fn() => $f->confirm($review, 3), $mode === 'audit'
            ? \RuntimeException::class : AccessDeniedException::class);
        self::assertSame($before, array_map($s->sql->rows(...), $tables));
    }

    public function testGenuineNewSchemaExternalZeroCanBeQualifiedWithoutInventingASchoolSubmission(): void
    {
        require_once dirname(__DIR__) . '/Support/PellReturnCodFixture.php';
        require_once dirname(__DIR__) . '/Support/PellWebCheckpointFixture.php';
        $f = new \Tests\Support\PellReturnCodFixture(reported: false, zeroNet: true);
        $e = $f->reports->exchange;
        $this->fixtures[] = $e;
        $origin = $f->reports->origin;
        $version = $e->f->ledger->load($origin)['version'];
        $bytes = PellWebCheckpointFixture::responseFor($e, $origin, schemaVersion: '5.0e');
        $reason = 'Fictional actual external zero in its independently reviewed schema.';
        $review = $e->service->reviewResponse(
            $origin,
            $version,
            $bytes,
            ['received_on' => '2027-01-06', 'reference' => 'FICTIONAL.COMPLETE.EXTERNAL.ZERO',
            'source_qualified' => true,
            'qualified' => true],
            $reason,
            web: true
        );
        $e->service->confirm(
            $origin,
            $version,
            $review['input'],
            $reason,
            new EntityId($review['operation_id']),
            $review['review_token']
        );
        $parent = $f->reports->posting->p->ledger->load($f->reports->posting->award);
        $money = array_map($e->f->sis->sql->rows(...), ['sis_account_entries', 'sis_journals', 'sis_pell_awards']);
        $e->f->grant('sis:person:ssn:read', false);
        $e->action($origin, $version + 1, ['kind' => 'reconcile_web', 'web_id' => $review['input']['file_id'],
            'previous_id' => null, 'credit_ids' => array_column($parent['definition']['financial_actions'], 'id'),
            'last_school_sequence' => 1, 'reference' => 'FICTIONAL.COMPLETE.CURRENT.HISTORY',
            ...array_fill_keys(PellWebReconciliationRules::FLAGS, true)]);
        self::assertSame(1, $e->service->reportingWorklist(2026, 'current')['items'][0]['counts']['current']);
        self::assertSame('cod-5.0e', $e->f->ledger->load($origin)['state']['web_responses'][0]['file']['protocol']);
        self::assertSame($money, array_map(
            $e->f->sis->sql->rows(...),
            ['sis_account_entries', 'sis_journals', 'sis_pell_awards']
        ));
        self::assertCount(1, $e->f->sis->sql->rows('sis_federal_exchanges'));
    }

    public function testActualNewSchemaCorrectedValuesRemainCThroughQualificationAndLaterConflict(): void
    {
        require_once dirname(__DIR__) . '/Support/PellCorrectionFixture.php';
        $f = new \Tests\Support\PellCorrectionFixture(web: true);
        $e = $f->return->reports->exchange;
        $this->fixtures[] = $e;
        $bytes = PellWebCheckpointFixture::responseFor($e, $f->root, 20000, 66, 1, 'C', schemaVersion: '5.0e');
        $r = $f->observe(\Tests\Support\PellCorrectionFixture::edit($bytes, '100.00'));
        $f->reconcile($f->input($r['input']['file_id']));
        $state = $e->f->ledger->load($f->root)['state'];
        self::assertSame('cod-5.0e', $state['web_responses'][0]['file']['protocol']);
        self::assertSame('C', $state['web_responses'][0]['result']['records'][4]['code']);
        self::assertSame(1, $e->service->reportingWorklist(2026, 'current')['items'][0]['counts']['current']);
        $f->observe(\Tests\Support\PellCorrectionFixture::edit($bytes, '50.00'));
        self::assertSame(1, $e->service->reportingWorklist(2026, 'review')['items'][0]['counts']['review']);
        self::assertSame([], $e->service->reportingWorklist(2026, 'current')['items']);
    }
}
