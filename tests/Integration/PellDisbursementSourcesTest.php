<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\Service\PellDisbursementSources;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;

final class PellDisbursementSourcesTest extends TestCase
{
    public function testGenuineCreditsKeepIndividualAmountsAndDatesAfterCurrentSettingsAndPeriodsClose(): void
    {
        require_once dirname(__DIR__) . '/Support/PellPostingFixture.php';
        $f = new \Tests\Support\PellPostingFixture();
        $f->save(5000);
        $f->save(15000);
        $s = $f->p->f->sap->sap->aid->g->sis;
        $sources = new PellDisbursementSources(
            $s->accounts,
            $s->ledgerControl(),
            new \Domain\Aid\Service\PellCashPaymentLedger(\EventStoreFixture::history($s->connection->queryBuilder()))
        );
        $parent = $f->p->ledger->load($f->award);
        $before = $s->transactions->run(fn() => $sources->capture($parent));
        self::assertSame([5000, 15000], array_column($before['items'], 'net_minor'));
        self::assertSame(['2027-01-06', '2027-01-06'], array_column($before['items'], 'disbursed_on'));
        self::assertSame(['2027-01-21', '2027-01-21'], array_column($before['items'], 'reporting_due_on'));
        $f->p->institution->settings = [];
        $s->clock->time = new \DateTimeImmutable('2028-01-01T20:00:00Z');
        self::assertSame($before, $s->transactions->run(fn() => $sources->capture($parent)));
        self::assertStringNotContainsString('FICTIONAL.', json_encode($before['items'], JSON_THROW_ON_ERROR));
    }

    public function testOriginalCreditReductionStaysSeparateFromG5BankRecoveryAndRetry(): void
    {
        require_once dirname(__DIR__) . '/Support/PellReturnBankFixture.php';
        $f = new \Tests\Support\PellReturnBankFixture();
        $cash = $f->returns->bank->f;
        $p = $cash->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $sources = new PellDisbursementSources($s->accounts, $s->ledgerControl(), $cash->ledger);
        $parent = $p->p->ledger->load($p->award);
        $before = $s->transactions->run(fn() => $sources->capture($parent));
        self::assertSame(20000, $before['items'][0]['gross_minor']);
        self::assertSame(5000, $before['items'][0]['reduced_minor']);
        self::assertSame(15000, $before['items'][0]['net_minor']);
        self::assertCount(1, $before['items'][0]['reductions']);
        $version = 4;
        foreach (['return_bank_failed', 'return_bank_recovered', 'return_bank_retry'] as $kind) {
            $input = $f->input($kind);
            $f->confirm($f->review($input), $input, $version++);
            $after = $s->transactions->run(fn() => $sources->capture($parent));
            self::assertSame($before['items'], $after['items']);
            self::assertNotSame($before['basis_hash'], $after['basis_hash']);
        }
        self::assertSame('2027-01-06', $after['items'][0]['disbursed_on']);
    }

    public function testAProtectedAwardActionWithoutItsAccountCreditCannotBecomeAReportingSource(): void
    {
        require_once dirname(__DIR__) . '/Support/PellPostingFixture.php';
        $f = new \Tests\Support\PellPostingFixture();
        $review = $f->review();
        $proposal = $review['proposal'];
        $root = $f->p->ledger->load($f->award);
        $definition = $root['definition'];
        $s = $f->p->f->sap->sap->aid->g->sis;
        $proposal['action']['cash_input'] = \Domain\Aid\Service\PellCashSources::input(
            $s->accounts->get(new \Domain\Finance\ValueObject\AccountId($f->account->value)),
            $f->input()['cash'],
            $definition['periods'][0],
            $proposal['action']['posted_on']
        );
        $proposal['action']['authorization'] = \Domain\Aid\ValueObject\PellCreditAuthorization::capture(
            $root,
            $proposal['action']['source_id']
        );
        $definition['financial_actions'][] = $proposal['action'];
        $operation = new EntityId($review['operation_id']);
        $s->transactions->run(fn() => $f->p->ledger->record(
            $f->award,
            $definition,
            'disburse',
            1,
            $proposal['basis_hash'],
            $proposal['input_hash'],
            new \Domain\Shared\EventSourcing\EventContext(
                $s->access->actor,
                $s->clock->now(),
                $operation,
                $operation,
                reason: 'Fictional incomplete financial acceptance.'
            )
        ));
        $sources = new PellDisbursementSources(
            $s->accounts,
            $s->ledgerControl(),
            new \Domain\Aid\Service\PellCashPaymentLedger(\EventStoreFixture::history($s->connection->queryBuilder()))
        );
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        $s->transactions->run(fn() => $sources->capture($f->p->ledger->load($f->award)));
    }
}
