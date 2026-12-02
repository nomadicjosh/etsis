<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\Service\PellFederalFence;
use Domain\Aid\Service\PellFederalReportChain;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\PellCorrectionFixture;

final class PellCorrectionReconciliationTest extends TestCase
{
    private ?PellCorrectionFixture $fixture = null;

    protected function tearDown(): void
    {
        $this->fixture?->return->reports->exchange->close();
    }

    public static function routes(): array
    {
        return ['school' => [false], 'web' => [true]];
    }

    public static function netCases(): array
    {
        return [[false, false], [false, true], [true, false], [true, true]];
    }

    #[DataProvider('netCases')]
    public function testActualCorrectedNetPreservesOriginalAndAdvancesReportingWithoutMoney(
        bool $web,
        bool $zeroNet
    ): void {
        require_once dirname(__DIR__) . '/Support/PellCorrectionFixture.php';
        $f = $this->fixture = new PellCorrectionFixture($web, $zeroNet);
        $e = $f->return->reports->exchange;
        $before = array_map($e->f->sis->sql->rows(...), ['sis_account_entries', 'sis_journals', 'sis_pell_awards']);
        $net = $zeroNet ? 0 : 10000;
        $observation = $f->observe($f->bytes($zeroNet ? '0' : '100.00'));
        $input = $f->input($observation['input']['file_id']);
        $root = $e->f->ledger->load($f->root);
        $o = $web ? $root['state']['web_responses'][0] : $root['state']['responses'][0];
        self::assertSame('complete', $o['result']['correction']['status']);
        self::assertSame($net, $o['result']['correction']['values']['amount_minor']);
        self::assertSame(['A', 'A', 'A', 'A', 'C'], array_column($o['result']['records'], 'code'));
        self::assertStringNotContainsString('PRIVATE', json_encode($o['result'], JSON_THROW_ON_ERROR));
        $e->f->grant('sis:person:ssn:read', false);
        $f->reconcile($input);
        $show = $e->service->show($f->root);
        self::assertTrue($show['correction_reconciliation_current']);
        self::assertSame($web ? 'web_reconciled' : 'corrected_reconciled', $show['status']);
        $parent = $f->return->reports->posting->p->ledger->load($f->return->reports->posting->award);
        $fence = new PellFederalFence($e->f->ledger);
        self::assertFalse($fence->hasExceptions($parent));
        $nodes = PellFederalReportChain::nodes($fence->inspect($parent));
        self::assertSame('C', $nodes[0]['code']);
        self::assertTrue($nodes[0]['accepted']);
        self::assertSame($net, $nodes[0]['amount_minor']);
        $f->return->accepted = new EntityId($web ? $input['response_id'] : $f->root->value);
        $context = $f->return->context();
        $f->return->confirm($f->return->review(), $context);
        self::assertTrue($f->return->context()['current']);
        self::assertNotNull($f->return->reports->posting->review());
        self::assertSame($before, array_map(
            $e->f->sis->sql->rows(...),
            ['sis_account_entries', 'sis_journals', 'sis_pell_awards']
        ));
        $e->f->grant('sis:person:ssn:read', true);
        $facts = $f->return->reports->facts($web ? $input['response_id'] : $f->root->value);
        $preview = $f->return->reports->review($facts)['proposal']['action']['preview']['disbursement'];
        self::assertSame(2, $preview['sequence']);
        self::assertSame($web ? 66 : 1, $preview['previous_sequence']);
        self::assertSame($net, $preview['amount_minor']);
    }
    #[DataProvider('routes')]
    public function testReaderUsesExplicitCorrectionsAndRedactsUnknownOrInvalidValues(bool $web): void
    {
        require_once dirname(__DIR__) . '/Support/PellCorrectionFixture.php';
        $f = $this->fixture = new PellCorrectionFixture($web);
        $e = $f->return->reports->exchange;
        $match = fn(string $bytes): array => $web
            ? $e->f->protocol()->correlateWeb($e->files->read($f->root), $bytes)->result()
            : $e->f->protocol()->correlate($e->files->read($f->root), $bytes)->result();
        foreach (['100', '100.0', '100.00'] as $value) {
            $c = $match($f->bytes($value))['correction'];
            self::assertSame('complete', $c['status']);
            self::assertSame(10000, $c['values']['amount_minor']);
        }
        foreach (
            [[null, 'DisbursementAmount', 'incomplete', 'unreported'],
            ['FICTIONAL.PRIVATE.VALUE', 'DisbursementAmount', 'incomplete', 'invalid'],
            ['1e2', 'DisbursementAmount', 'incomplete', 'invalid'],
            ['100.001', 'DisbursementAmount', 'incomplete', 'invalid'],
            ['FICTIONAL.PRIVATE.VALUE', 'FICTIONAL.PRIVATE.FIELD', 'unsupported', 'unsupported']] as $case
        ) {
            [$value, $field, $status, $state] = $case;
            $result = $match($f->bytes($value, $field));
            self::assertSame($status, $result['correction']['status']);
            self::assertSame($state, $result['correction']['edits'][0]['state']);
            self::assertNull($result['correction']['edits'][0]['value']);
            self::assertStringNotContainsString('PRIVATE', json_encode($result, JSON_THROW_ON_ERROR));
        }
        $doc = \Infrastructure\Aid\Cod\CodXml::document($f->bytes());
        $value = $doc->getElementsByTagNameNS(
            \Infrastructure\Aid\Cod\CodSchemaCatalog::XML_NAMESPACE,
            'ResponseErrorValue'
        )->item(0);
        $value->textContent = '';
        $value->setAttributeNS('http://www.w3.org/2001/XMLSchema-instance', 'xsi:nil', 'true');
        self::assertSame('nil', $match($doc->saveXML())['correction']['edits'][0]['state']);
        $conflict = PellCorrectionFixture::edit($f->bytes(), '50.00');
        self::assertSame('contradictory', $match($conflict)['correction']['status']);
        if (!$web) {
            $bytes = $e->disbursementResponse($f->root);
            $bytes = str_replace(
                '<DisbursementAmount>200.00</DisbursementAmount>',
                '<DisbursementAmount>300.00</DisbursementAmount>',
                $bytes
            );
            $result = $match($bytes);
            self::assertSame('review_required', $result['status']);
            self::assertSame('contradictory', $result['correction']['status']);
            self::assertSame(20000, $result['correction']['values']['amount_minor']);
        }
    }

    private function refuses(callable $work, string $class = \InvalidArgumentException::class): void
    {
        try {
            $work();
        } catch (\Throwable $e) {
            self::assertInstanceOf($class, $e);
            return;
        }
        self::fail('An unqualified correction was accepted.');
    }

    #[DataProvider('routes')]
    public function testMismatchedNetCannotQualifyOrCreateMoney(bool $web): void
    {
        require_once dirname(__DIR__) . '/Support/PellCorrectionFixture.php';
        $f = $this->fixture = new PellCorrectionFixture($web);
        $e = $f->return->reports->exchange;
        $r = $f->observe($f->bytes('150.00'));
        $input = $f->input($r['input']['file_id']);
        $before = array_map($e->f->sis->sql->rows(...), ['sis_history_events', 'sis_history_operations',
            'sis_federal_exchanges', 'sis_account_entries', 'sis_journals']);
        $this->refuses(fn() => $f->reconcile($input));
        self::assertSame($before, array_map($e->f->sis->sql->rows(...), ['sis_history_events', 'sis_history_operations',
            'sis_federal_exchanges', 'sis_account_entries', 'sis_journals']));
        self::assertSame($web ? 'web_review_required' : 'review_required', $e->service->show($f->root)['status']);
        self::assertFalse($e->service->show($f->root)['correction_sources'][0]['current']);
    }

    #[DataProvider('routes')]
    public function testExactReceiptAndCurrentResolutionDutyAreRequiredWithoutSsnRead(bool $web): void
    {
        require_once dirname(__DIR__) . '/Support/PellCorrectionFixture.php';
        $f = $this->fixture = new PellCorrectionFixture($web);
        $e = $f->return->reports->exchange;
        $r = $f->observe();
        $input = $f->input($r['input']['file_id']);
        $e->f->grant('sis:person:ssn:read', false);
        $version = $e->f->ledger->load($f->root)['version'];
        $reason = 'Fictional independent corrected financial checkpoint.';
        $r = $e->service->review($f->root, $version, $input, $reason);
        self::assertArrayNotHasKey('basis', $r['proposal']['action']);
        self::assertArrayNotHasKey('reduction_events', $r['proposal']['action']['preview']);
        $confirm = fn() => $e->service->confirm(
            $f->root,
            $version,
            $input,
            $reason,
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        $e->f->grant('sis:aid:exchange:resolve', false);
        $this->refuses($confirm, \Domain\Shared\Exception\AccessDeniedException::class);
        $e->f->grant('sis:aid:exchange:resolve', true);
        $saved = $confirm();
        self::assertSame($saved, $confirm());
        $e->f->grant('sis:aid:exchange:resolve', false);
        $this->refuses($confirm, \Domain\Shared\Exception\AccessDeniedException::class);
    }

    public static function unresolved(): array
    {
        $cases = [];
        foreach ([false, true] as $web) {
            foreach (['missing', 'date', 'ancestor', 'previous'] as $mode) {
                $cases[($web ? 'web' : 'school') . ':' . $mode] = [$web, $mode];
            }
        }
        return $cases;
    }

    #[DataProvider('unresolved')]
    public function testUnknownCorrectionsAndChangedOriginalFactsRemainFenced(bool $web, string $mode): void
    {
        require_once dirname(__DIR__) . '/Support/PellCorrectionFixture.php';
        $f = $this->fixture = new PellCorrectionFixture($web);
        $bytes = match ($mode) {
            'missing' => $f->bytes(null),
            'date' => PellCorrectionFixture::edit($f->bytes(), '2027-01-07', 'DisbursementDate'),
            'ancestor' => str_replace('<ResponseCode>A</ResponseCode>', '<ResponseCode>C</ResponseCode>', $f->bytes()),
            default => $f->bytes(),
        };
        $r = $f->observe($bytes);
        $input = $f->input($r['input']['file_id']);
        if ($mode === 'previous') {
            $input['previous_id'] = $f->root->value;
        }
        $this->refuses(fn() => $f->reconcile($input));
        $e = $f->return->reports->exchange;
        $parent = $f->return->reports->posting->p->ledger->load($f->return->reports->posting->award);
        self::assertTrue((new PellFederalFence($e->f->ledger))->hasExceptions($parent));
        self::assertCount(0, $e->f->ledger->load($f->root)['state']['correction_reconciliations']);
    }

    public static function finalRaces(): array
    {
        return [['audit'], ['duty'], ['source_read'], ['financial']];
    }

    #[DataProvider('finalRaces')]
    public function testAuditAuthorityAndGenuineFinancialRacesRollBackTheCorrection(string $mode): void
    {
        require_once dirname(__DIR__) . '/Support/PellCorrectionFixture.php';
        $f = $this->fixture = new PellCorrectionFixture();
        $e = $f->return->reports->exchange;
        $observation = $f->observe();
        $input = $f->input($observation['input']['file_id']);
        $reason = 'Fictional final corrected source validation.';
        $audit = new class ($f, $mode) implements \Domain\Audit\Repository\AuditTrail {
            public bool $active = false;
            public function __construct(private PellCorrectionFixture $f, private string $mode)
            {
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                $target = $this->mode === 'source_read' ? 'federal_exchange.correction_source_read'
                : 'federal_exchange.action_recorded';
                if (!$this->active || $action !== $target) {
                    return;
                }
                $this->active = false;
                $e = $this->f->return->reports->exchange;
                if (in_array($this->mode, ['audit', 'source_read'], true)) {
                    throw new \RuntimeException('Fictional mandatory correction audit failure.');
                }
                if ($this->mode === 'duty') {
                    $e->f->grant('sis:aid:exchange:resolve', false);
                } else {
                    $this->f->return->accepted = $this->f->root;
                    $c = $this->f->return->context();
                    $this->f->return->confirm($this->f->return->review(), $c);
                    $this->f->return->reports->posting->save(5000);
                }
            }
        };
        $e->service = $e->make($audit);
        $version = $e->f->ledger->load($f->root)['version'];
        $r = $e->service->review($f->root, $version, $input, $reason);
        $tables = ['sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_pell_awards',
            'sis_federal_exchanges', 'sis_account_entries', 'sis_journals', 'sis_access_user_permissions'];
        $before = array_map($e->f->sis->sql->rows(...), $tables);
        $audit->active = true;
        $this->refuses(fn() => $e->service->confirm(
            $f->root,
            $version,
            $input,
            $reason,
            new EntityId($r['operation_id']),
            $r['review_token']
        ), match ($mode) {
                'audit', 'source_read' => \RuntimeException::class,
                'duty' => \Domain\Shared\Exception\AccessDeniedException::class,
                default => \Domain\Shared\Exception\ConcurrentModificationException::class,
        });
        self::assertSame($before, array_map($e->f->sis->sql->rows(...), $tables));
    }
    public function testForgedPredecessorEventIsRejectedWhileOriginalSubmissionAndCRemainRecorded(): void
    {
        require_once dirname(__DIR__) . '/Support/PellCorrectionFixture.php';
        $f = $this->fixture = new PellCorrectionFixture();
        $e = $f->return->reports->exchange;
        $o = $f->observe();
        $f->reconcile($f->input($o['input']['file_id']));
        $root = $e->f->ledger->load($f->root);
        self::assertSame(20000, $root['state']['request']['preview']['disbursement']['amount_minor']);
        self::assertStringContainsString(
            '<DisbursementAmount>200.00</DisbursementAmount>',
            $e->files->read($f->root)->bytes()
        );
        self::assertSame('C', $root['state']['responses'][0]['result']['records'][4]['code']);
        $e->f->sis->clock->time = $e->f->sis->clock->time->modify('+1 day');
        $f->observe();
        $root = $e->f->ledger->load($f->root);
        $a = array_intersect_key($root['state']['correction_reconciliations'][0], array_flip([
            ...\Domain\Aid\ValueObject\PellCorrectionReconciliationRules::INPUT, 'basis', 'preview']));
        $a['basis']['root'] = PellFederalReportChain::position($root);
        $a['basis']['observations'] = \Domain\Aid\ValueObject\PellCorrectionReconciliationRules::observations(
            $root['state'],
            'school',
            1
        );
        $now = $e->f->sis->clock->now();
        self::assertSame(
            'corrected_reconciled',
            \Domain\Aid\ValueObject\PellCorrectionReconciliationRules::apply(
                $root['state'],
                $a,
                ['version' => $root['version'] + 1, 'on' => $now->format('Y-m-d'),
                'effective_at' => $now->format(DATE_ATOM)]
            )['status']
        );
        $a['basis']['root']['event_id'] = EntityId::generate()->value;
        $before = $e->f->sis->sql->rows('sis_history_events');
        $this->refuses(fn() => $e->f->ledger->record(
            $f->root,
            $a,
            $root['version'],
            str_repeat('a', 64),
            str_repeat('b', 64),
            new \Domain\Shared\EventSourcing\EventContext(
                $e->f->sis->access->actor,
                $now,
                EntityId::generate(),
                reason: 'Fictional forged corrected source event.'
            )
        ));
        self::assertSame($before, $e->f->sis->sql->rows('sis_history_events'));
    }
}
