<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\Service\PellFederalFence;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Tests\Support\PellWebCheckpointFixture;

final class PellWebCheckpointTest extends TestCase
{
    private array $fixtures = [];

    private function fixture(bool $accepted = true): PellWebCheckpointFixture
    {
        require_once dirname(__DIR__) . '/Support/PellWebCheckpointFixture.php';
        $f = new PellWebCheckpointFixture($accepted);
        $this->fixtures[] = $f;
        return $f;
    }

    protected function tearDown(): void
    {
        foreach ($this->fixtures as $f) {
            $f->exchange->close();
        }
    }

    public function testActualWebAcceptanceRetainsItsOwnSourceWithoutInventingASchoolDisbursementOrMoney(): void
    {
        $f = $this->fixture();
        $e = $f->exchange;
        $before = array_map($e->f->sis->sql->rows(...), ['sis_account_entries', 'sis_journals', 'sis_pell_awards']);
        $original = $e->f->ledger->load($f->origin)['state']['responses'];
        $r = $f->review();
        self::assertSame('web_response', $r['input']['kind']);
        self::assertSame(66, $r['proposal']['action']['result']['checkpoint']['sequence']);
        self::assertSame(0, $r['proposal']['action']['result']['checkpoint']['amount_minor']);
        $saved = $f->confirm($r, 3);
        self::assertSame($saved, $f->confirm($r, 3));
        $state = $e->f->ledger->load($f->origin)['state'];
        self::assertSame('web_review_required', $state['status']);
        self::assertSame($original, $state['responses']);
        self::assertSame('accepted', $state['web_responses'][0]['result']['status']);
        self::assertNotSame(
            $state['request']['file']['external_id'],
            $state['web_responses'][0]['file']['external_id']
        );
        self::assertSame($f->bytes, $e->files->read(new EntityId($state['web_responses'][0]['file']['id']))->bytes());
        self::assertCount(1, $e->f->sis->sql->rows('sis_federal_exchanges'));
        self::assertSame($before, array_map($e->f->sis->sql->rows(...), ['sis_account_entries', 'sis_journals',
            'sis_pell_awards']));
        $view = $e->service->show($f->origin);
        self::assertStringNotContainsString('000001234', json_encode($view));
        self::assertCount(1, $view['web_responses']);
    }

    public function testIndependentWebEvidenceReactivatesACustodyFenceWithoutPretendingThePreparedFileWasSent(): void
    {
        $f = $this->fixture(false);
        $e = $f->exchange;
        $f->confirm($f->review(), 1);
        $state = $e->f->ledger->load($f->origin)['state'];
        self::assertSame([], $state['handoffs']);
        self::assertSame([], $state['transfers']);
        self::assertSame([], $state['responses']);
        $parent = $e->f->pell->ledger->load(new EntityId($e->f->award['id']));
        self::assertTrue((new PellFederalFence($e->f->ledger))->hasExceptions($parent));
        try {
            $e->action($f->origin, 2, $e->release());
            self::fail('Known independent federal web evidence was erased through an untransmitted release.');
        } catch (\InvalidArgumentException) {
            self::assertSame('web_review_required', $e->service->show($f->origin)['status']);
        }
    }

    public function testInvalidPrivateUploadsAndQualificationsStayOutOfExceptionArguments(): void
    {
        $f = $this->fixture();
        $e = $f->exchange;
        $before = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');
        try {
            $sentinel = 'FICTIONAL.PRIVATE.WEB.UPLOAD.SENTINEL';
            $facts = ['received_on' => '2027-01-07', 'reference' => $sentinel,
                'source_qualified' => false, 'qualified' => true];
            foreach ([$sentinel, $f->bytes] as $bytes) {
                try {
                    $e->service->reviewResponse($f->origin, 3, $bytes, $facts, $sentinel, true);
                    self::fail('An unqualified private web response was accepted.');
                } catch (\InvalidArgumentException $error) {
                    $trace = json_encode($error->getTrace(), JSON_THROW_ON_ERROR);
                    self::assertStringNotContainsString($sentinel, $trace);
                    self::assertStringNotContainsString('000001234', $trace);
                }
            }
        } finally {
            ini_set('zend.exception_ignore_args', $before);
        }
    }

    private function snapshot(PellWebCheckpointFixture $f): array
    {
        return array_map($f->exchange->f->sis->sql->rows(...), ['sis_history_events', 'sis_history_streams',
            'sis_history_operations', 'sis_federal_exchanges', 'sis_pell_awards', 'sis_account_entries',
            'sis_journals', 'sis_access_user_permissions']);
    }

    private function refuses(callable $work, string $type = \InvalidArgumentException::class): void
    {
        try {
            $work();
        } catch (\Throwable $error) {
            self::assertInstanceOf($type, $error);
            return;
        }
        self::fail('An invalid independent web response was accepted.');
    }

    public function testForeignIdentitySchoolYearOrdinaryResponseAndOriginalDocumentCannotBeMisassociated(): void
    {
        $f = $this->fixture();
        $before = $this->snapshot($f);
        $original = $f->exchange->files->read($f->origin)->externalId;
        $doc = \Infrastructure\Aid\Cod\CodXml::document($f->bytes);
        $x = new \DOMXPath($doc);
        $x->registerNamespace('c', \Infrastructure\Aid\Cod\CodSchemaCatalog::XML_NAMESPACE);
        $webId = $x->query('//c:TransmissionData/c:DocumentID')->item(0)->textContent;
        foreach (
            [
            str_replace('000001234', '000004321', $f->bytes),
            str_replace('22222222', '33333333', $f->bytes),
            str_replace('<FinancialAwardYear>2027', '<FinancialAwardYear>2028', $f->bytes),
            str_replace('>WB<', '>RS<', $f->bytes),
            str_replace($webId, $original, $f->bytes),
            ] as $bad
        ) {
            $this->refuses(fn() => $f->review($bad));
        }
        self::assertSame($before, $this->snapshot($f));
    }

    public static function observedCodes(): array
    {
        return [['R'], ['C']];
    }

    #[DataProvider('observedCodes')]
    public function testActualRejectedAndCorrectedWebRecordsRemainIndependentPendingFacts(string $code): void
    {
        $f = $this->fixture();
        $bytes = $f->response(10000, code: $code);
        $r = $f->review($bytes);
        self::assertSame('review_required', $r['proposal']['action']['result']['status']);
        $f->confirm($r, 3);
        $state = $f->exchange->f->ledger->load($f->origin)['state'];
        self::assertSame($code, $state['web_responses'][0]['result']['records'][4]['code']);
        self::assertSame('web_review_required', $state['status']);
        self::assertSame([], $state['web_reconciliations']);
    }

    public function testOmittedActualnessIsRetainedAsUnknownAndNeverInferredFromTheWebSequence(): void
    {
        $f = $this->fixture();
        $bytes = str_replace('<DisbursementReleaseIndicator>true</DisbursementReleaseIndicator>', '', $f->bytes);
        $r = $f->review($bytes);
        self::assertNull($r['proposal']['action']['result']['checkpoint']['actual']);
        $f->confirm($r, 3);
        self::assertNull($f->exchange->service->show($f->origin)['web_responses'][0]['result']['checkpoint']['actual']);
    }

    public function testDuplicateBytesAndCompetingReviewsCannotRecordTheSameObservationAgain(): void
    {
        $f = $this->fixture();
        $one = $f->review();
        $two = $f->review();
        $f->confirm($one, 3);
        $before = $this->snapshot($f);
        $this->refuses(fn() => $f->review());
        $this->refuses(fn() => $f->confirm($two, 3), ConcurrentModificationException::class);
        self::assertSame($before, $this->snapshot($f));
    }

    public function testHistoricalWebReceiptSurvivesLaterObservationsExpiryAndDisabledSetupUnderCurrentSsnDuty(): void
    {
        $f = $this->fixture();
        $e = $f->exchange;
        $e->f->grant('sis:aid:exchange:resolve', false);
        $one = $f->review();
        $saved = $f->confirm($one, 3);
        $e->f->sis->clock->time = $e->f->sis->clock->time->modify('+1 second');
        $f->confirm($f->review($f->response(1000, 67, 66)), 4);
        $e->f->pell->institution->settings = [];
        $e->f->sis->clock->time = $e->f->sis->clock->time->modify('+2 days');
        $before = $this->snapshot($f);
        self::assertSame($saved, $f->confirm($one, 3));
        self::assertSame($before, $this->snapshot($f));
        self::assertCount(2, $e->service->show($f->origin)['web_responses']);
        $e->f->grant('sis:person:ssn:read', false);
        $this->refuses(fn() => $f->confirm($one, 3), AccessDeniedException::class);
    }

    public static function finalAudits(): array
    {
        return [['audit'], ['duty'], ['evidence']];
    }

    #[DataProvider('finalAudits')]
    public function testMandatoryAuditCurrentDutyAndNestedEvidenceRacesRollBackObservation(string $mode): void
    {
        $f = $this->fixture();
        $audit = new class ($f, $mode) implements AuditTrail {
            public function __construct(private PellWebCheckpointFixture $f, private string $mode)
            {
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action !== 'federal_exchange.action_recorded') {
                    return;
                }
                if ($this->mode === 'audit') {
                    throw new \RuntimeException('Fictional mandatory web audit failure.');
                }
                $e = $this->f->exchange;
                if ($this->mode === 'duty') {
                    $e->f->grant('sis:person:ssn:read', false);
                    return;
                }
                $service = $e->service;
                $e->service = $e->make();
                try {
                    $e->f->sis->clock->time = $e->f->sis->clock->time->modify('+1 second');
                    $this->f->confirm($this->f->review($this->f->response(1000, 67, 66)), 4);
                } finally {
                    $e->service = $service;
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
        $this->refuses(fn() => $f->confirm($r, 3), $mode === 'audit' ? \RuntimeException::class :
            ($mode === 'duty' ? AccessDeniedException::class : ConcurrentModificationException::class));
        self::assertSame($before, $this->snapshot($f));
    }
}
