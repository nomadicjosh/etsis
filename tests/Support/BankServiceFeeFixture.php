<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Admissions\Service\ApplicationFormService;
use Domain\Portal\Service\HostedCheckout;
use Domain\ServiceFee\Service\ServiceFeeCheckout;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlApplicationFormRepository;
use Infrastructure\Persistence\Repository\SqlServiceFeeRepository;

final class BankServiceFeeFixture
{
    public PaymentGatewayFixture $g;
    public EntityId $fee;
    public EntityId $person;
    public ?EntityId $student = null;
    public EntityId $bank;
    public EntityId $clearing;
    public EntityId $liability;
    public ServiceFeeCheckout $checkout;
    public array $target;
    public ?ApplicationFormService $forms = null;
    public ?EntityId $form = null;

    public function __construct(
        public string $purpose = 'transcript',
        bool $dual = false,
        ?\Domain\Audit\Repository\AuditTrail $audit = null,
    ) {
        require_once __DIR__ . '/PaymentGatewayFixture.php';
        $g = $this->g = new PaymentGatewayFixture();
        $s = $g->sis;
        $this->clearing = $g->ledger->addAccount('BANK.CLEAR', 'Fictional fee bank clearing', 'USD', 'asset');
        $this->bank = new EntityId($g->save('connection', array_replace($g->input, [
            'collection' => 'ach', 'name' => 'Fictional fee bank connection', 'asset_id' => $this->clearing->value,
        ]))['id']);
        $g->save('route', ['purpose' => $purpose, 'currency' => 'USD', 'version' => 1,
            'connection_id' => $dual ? $g->connection->value : $this->bank->value,
            ...($dual ? ['alternate_connection_id' => $this->bank->value] : [])]);
        $this->liability = $g->ledger->addAccount('UNEARN', 'Fictional unearned fees', 'USD', 'liability');
        $expense = $g->ledger->addAccount('COST', 'Fictional processing cost', 'USD', 'expense');
        $review = $s->studentLedger()->reviewServiceFees('USD', [
            'cash' => $g->bank->value, 'liability' => $this->liability->value, 'expense' => $expense->value,
            'application' => $g->income->value, 'transcript' => $g->income->value, 'recognition' => 'receipt',
        ], 'Approve fictional fee recognition.');
        $s->studentLedger()->confirm($review['review_token']);
        if ($purpose === 'transcript') {
            $student = $s->student();
            $this->student = $student->id;
            $this->person = $student->personId;
            $this->target = ['student_id' => $student->id->value];
        } else {
            $this->person = $s->legacyPerson($s->access->actor, 'Fictional', 'Prospect')->id;
            $forms = new ApplicationFormService(
                new SqlApplicationFormRepository($s->sql),
                $s->admissionsService(),
                $s->access,
                $s->transactions,
                $s->audit,
                $s->submissionService()
            );
            $form = $forms->save(null, $s->program, 'Fictional application form', [
                ['key' => 'statement', 'label' => 'Statement', 'type' => 'textarea', 'required' => true],
            ], null);
            $forms->publish($form->id, 0);
            $this->forms = $forms;
            $this->form = $form->id;
            $this->target = ['program_id' => $s->program->value, 'term_id' => $s->term->value];
        }
        $s->fees()->savePolicy($purpose, 0, 2500, 'USD', true);
        $this->fee = new EntityId($s->fees()->prepare($this->person, $purpose, $this->target, 'staff')['fee_id']);
        $this->checkout = new ServiceFeeCheckout(
            $s->fees(),
            new SqlServiceFeeRepository($s->sql, $s->financeRecoveryCopies()),
            $g->campus->payments,
            $g->gateway,
            new HostedCheckout(
                $g->campus->payments,
                $g->gateway,
                $g->campus->cipher,
                $s->transactions,
                $s->clock,
                $g->campus->captureLedger($g->gateway)
            ),
            $s->admissions,
            $s->access,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            $s->feeLedger()
        );
    }

    public function start(?string $method = 'ach'): EntityId
    {
        $this->checkout->checkout($this->fee, $method);
        return new EntityId($this->g->campus->payments->activeFee(
            $this->fee,
            $this->g->sis->clock->now()->getTimestamp()
        )['id']);
    }

    public function observe(EntityId $payment, string $state, int $received = 0): void
    {
        $row = $this->g->campus->payments->find($payment);
        $this->g->client->states[$payment->value] = ['state' => $state, 'session' => $row['session_id'],
            'intent' => 'pi_test_' . $payment->value, 'authorized_minor' => (int) $row['amount_minor'],
            'currency' => $row['currency'], 'received_minor' => $received];
        $this->g->campus->payments->wake($payment, $this->g->sis->clock->now()->getTimestamp());
    }

    public function confirm(array $review): array
    {
        return $this->g->sis->fees()->confirm(
            $this->fee,
            new EntityId($review['operation_id']),
            $review['action'],
            $review['details'],
            $review['reason'],
            $review['revision'],
            $review['review_token']
        );
    }
}
