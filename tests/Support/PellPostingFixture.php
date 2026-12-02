<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Aid\Service\PellPostingService;
use Domain\Aid\ValueObject\PellFinancialActions;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\Enum\EntryType;
use Domain\Finance\StudentAccount;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;

final class PellPostingFixture
{
    public PellAwardFixture $p;
    public PellPostingService $service;
    public EntityId $student;
    public EntityId $account;
    public EntityId $counterpart;
    public EntityId $award;

    public function __construct(?PellAwardFixture $approved = null, int $chargeMinor = 10000)
    {
        require_once __DIR__ . '/PellAwardFixture.php';
        $this->p = $approved ?? new PellAwardFixture();
        $a = $this->p->f->sap->sap->aid;
        $s = $a->g->sis;
        $this->student = $a->student;
        $this->award = $approved === null ? new EntityId($this->p->save()['id'])
        : \Domain\Aid\Service\PellAwardLedger::id($this->student, 2026);
        $r = $s->studentLedger()->reviewPeriod(
            'USD',
            'Fictional winter accounting',
            '2026-12-01',
            '2027-06-30',
            'Open fictional winter accounting period.'
        );
        $s->studentLedger()->confirm($r['review_token']);
        $this->counterpart = $a->g->ledger->addAccount('PELL', 'Fictional approved Pell liability', 'USD', 'liability');
        $period = $this->p->ledger->load($this->award)['definition']['periods'][0]['source']['period_id'];
        $account = StudentAccount::open(new AccountId(), $this->student, new EntityId($period), 'USD');
        if ($chargeMinor > 0) {
            $account->post(
                EntityId::generate(),
                EntryType::Charge,
                new Money($chargeMinor, 'USD'),
                $s->access->actor,
                true
            );
        }
        $s->transactions->run(fn() => $s->accounts->save($account, $s->financialCommands()->context(
            $s->access->actor,
            EntityId::generate(),
            'Fictional actual tuition charge.'
        )));
        $this->account = new EntityId((string) $account->aggregateId());
        $s->clock->time = new \DateTimeImmutable('2027-01-06T20:00:00+00:00');
        $this->service = $this->make();
    }

    public function make(
        ?AuditTrail $audit = null,
        ?\Domain\Aid\Repository\PellPostingChoices $choices = null,
    ): PellPostingService {
        $s = $this->p->f->sap->sap->aid->g->sis;
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        return new PellPostingService(
            $this->p->ledger,
            $this->p->service,
            $this->p->institution,
            $this->p->f->service,
            new \Domain\Aid\Service\PellFederalFence(new \Domain\Aid\Service\FederalExchangeLedger(
                new \Infrastructure\Persistence\Repository\SqlFederalExchangeRepository($s->sql),
                $history
            )),
            new \Domain\Aid\Service\PellCashPaymentLedger($history),
            $choices ?? new \Infrastructure\Persistence\Repository\SqlPellPostingChoices($s->sql),
            $s->accounts,
            $s->ledgerControl(),
            $s->admissions,
            new SqlStudentRecordRepository($s->sql),
            $this->p->f->sap->sap->aid->g->roles,
            $s->access,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock)
        );
    }

    public function input(int $minor = 5000): array
    {
        $s = $this->p->f->sap->sap->aid->g->sis;
        $account = $s->accounts->get(new AccountId($this->account->value));
        $award = $this->p->ledger->load($this->award);
        $cash = ['credits' => [], 'charges' => [], 'cash_payments' => [], 'lots' => [],
            'reference' => 'FICTIONAL.COMPLETE.CASH.POSITION', 'qualifications' => array_fill_keys([
                'inventory_qualified', 'classification_qualified', 'allowability_qualified', 'cash_qualified',
                'original_creation_qualified', 'ordinary_deadline_qualified',
            ], true)];
        foreach ($account->entries() as $entry) {
            if (
                $entry['reversed'] || isset($entry['corrected_by_operation_id']) ||
                $entry['type'] === 'charge_credit' || isset($entry['pell_cash_restoration_id']) ||
                isset($entry['pell_cash_check_void_id']) ||
                    isset($entry['pell_program_return_id'])
            ) {
                continue;
            }
            if ($entry['type'] === 'charge') {
                $cash['charges'][] = [
                    'id' => $entry['operation_id'], 'allowable_minor' => $entry['remaining_charge_minor'],
                ];
            } else {
                $cash[$entry['type'] === 'payment' ? 'credits' : 'cash_payments'][] =
                ['id' => $entry['operation_id'], 'title_iv' => isset($entry['pell_award_id'])];
            }
        }
        $cashLedger = new \Domain\Aid\Service\PellCashPaymentLedger(
            \EventStoreFixture::history($s->connection->queryBuilder())
        );
        $prior = $cashLedger->position($award, $this->account->value);
        if ($prior !== null) {
            $cash['lots'] = array_map(static fn(array $lot): array => array_intersect_key(
                $lot,
                array_flip(['id', 'created_on', 'outstanding_minor'])
            ), $prior['cash_after']['lots']);
        }
        return ['account_id' => $this->account->value, 'source_id' => $this->p->caseId->value,
            'amount_minor' => $minor, 'counterpart_id' => $this->counterpart->value,
            'notice' => ['sent_at' => '2026-12-21T11:00:00+00:00', 'sent_on' => '2026-12-21',
                'reference' => 'FICTIONAL.ACTUAL.PRIOR.NOTICE',
                'award_minor' => 369750, 'qualified' => true], 'funding_reference' => 'FICTIONAL.FUNDING.CASH.METHOD',
            'requirements_reference' => 'FICTIONAL.ACTUAL.PAYMENT.DAY.REVIEW',
            'qualifications' => array_fill_keys(PellFinancialActions::QUALIFICATIONS, true), 'cash' => $cash];
    }

    public function review(?array $input = null): array
    {
        $s = $this->p->f->sap->sap->aid->g->sis;
        return $this->service->review(
            $this->student,
            2026,
            $this->p->ledger->load($this->award)['version'],
            $s->accounts->get(new AccountId($this->account->value))->playhead(),
            $input ?? $this->input(),
            'Fictional actual Pell account credit.'
        );
    }

    public function save(int $minor = 5000): array
    {
        $s = $this->p->f->sap->sap->aid->g->sis;
        $input = $this->input($minor);
        $version = $this->p->ledger->load($this->award)['version'];
        $accountVersion = $s->accounts->get(new AccountId($this->account->value))->playhead();
        $review = $this->review($input);
        return $this->service->confirm(
            $this->student,
            2026,
            $version,
            $accountVersion,
            $input,
            'Fictional actual Pell account credit.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
    }
}
