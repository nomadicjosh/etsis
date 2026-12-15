<?php

declare(strict_types=1);

namespace Domain\Finance;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Codefy\Domain\Metadata;
use DomainException;
use Domain\Finance\Enum\EntryType;
use Domain\Finance\Enum\ChargeSource;
use Domain\Finance\Event\AccountEntryWasPosted;
use Domain\Finance\Event\AccountChargeWasCredited;
use Domain\Finance\Event\AccountPaymentDetailsWereChanged;
use Domain\Finance\ValueObject\PaymentDetails;
use Domain\Finance\ValueObject\RefundAllocation;
use Domain\Finance\ValueObject\RegistrationPrice;
use Domain\Finance\Event\AccountEntryWasCorrected;
use Domain\Finance\Event\AccountEntryWasReversed;
use Domain\Finance\Event\StudentAccountWasOpened;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\Exception\ValidationException;

use function Codefy\Framework\Helpers\trans;

/**
 * @phpstan-type AccountEntry array{operation_id:string,type:string,minor:int,currency:string,reversed:bool,
 *     corrects_operation_id?:string,corrected_by_operation_id?:string,source_operation_id?:string,
 *     credited_minor?:int,remaining_charge_minor?:int,linked_credit_count?:int,reversed_with_operation_id?:string,refund_allocations?:list<array{payment_operation_id:string,amount_minor:int}>,
 *     charge_source?:string,charge_source_label?:string,aid_package_id?:string,
 *     registration_price?:array{enrollment_id:string,rule_id:string,name:string,credits_milli:int,rate_minor:int,currency:string,rounding:string},
 *     linked_refund_minor?:int,linked_refund_count?:int,remaining_refundable_minor?:int}
 * @phpstan-type LinkedEntryResult array{status:string,operation_id:string,source_operation_id:string,
 *     balance_minor:int,position:int}
 * @phpstan-type ReversalResult array{status:string,operation_id:string,balance_minor:int,position:int}
 * @phpstan-type PostingResult array{status:string,operation_id:string,balance_minor:int,position:int}
 * @phpstan-type PaymentDetailsResult array{status:string,operation_id:string,entry_operation_id:string,
 *     balance_minor:int,position:int}
 */
final class StudentAccount extends EventSourcedAggregate
{
    private EntityId $studentId;
    private EntityId $termId;
    private Money $balance;
    /** @var array<string, array{type: string, minor: int, currency: string}> */
    private array $operations = [];
    /** @var array<string, true> */
    private array $reversedOperations = [];
    /** @var array<string, true> Explicitly staff-recorded sources; earlier unknown provenance stays unknown. */
    private array $staffRecorded = [];
    /** @var array<string, string> */
    private array $correctedBy = [];
    /** @var array<string, array{actor:string,hash:string,result:LinkedEntryResult}> */
    private array $corrections = [];
    /** @var array<string, array{actor:string,hash:string,result:PostingResult}> */
    private array $postingReceipts = [];

    /** @var array<string,string> Monetary replacements share one logical receipt. */
    private array $receiptRoots = [];
    /** @var array<string,PaymentDetails> Current details; absence means not recorded. */
    private array $paymentDetails = [];
    /** @var array<string,PaymentDetails> Opening snapshots keep raw posting retries stable after corrections. */
    private array $openingPaymentDetails = [];
    /** @var array<string, \Domain\Finance\ValueObject\GatewayReceipt> */
    private array $gatewayReceipts = [];
    /** @var array<string,array{actor:string,hash:string,result:PaymentDetailsResult}> */
    private array $paymentDetailsReceipts = [];

    /** @var array<string,array{actor:string,hash:string,result:ReversalResult}> */
    private array $reversalReceipts = [];

    /** @var array<string,string> Credit entry to original charge. */
    private array $chargeCreditSources = [];
    /** @var array<string,list<string>> Indexed per charge; statement work stays linear. */
    private array $creditsByCharge = [];
    /** @var array<string,string> Credits reversed atomically with their parent charge. */
    private array $reversedWith = [];
    /** @var array<string,array{actor:string,hash:string,result:LinkedEntryResult}> */
    private array $chargeCreditReceipts = [];
    /** @var array<string,string> Credit operation to its retained enrollment source. */
    private array $withdrawalCredits = [];

    /** @var array<string,RefundAllocation> Explicit recorded funding; never inferred from balances. */
    private array $refundAllocations = [];
    /** @var array<string,array{minor:int,count:int}> Active linked totals by logical payment receipt. */
    private array $refundTotals = [];
    /** @var array<string,string> The currently posted payment in each original/replacement family. */
    private array $activePaymentByReceipt = [];

    /** @var array<string,RegistrationPrice> */
    private array $registrationPrices = [];
    /** @var array<string,list<string>> */
    private array $registrationCharges = [];

    /** @return list<EntityId> Includes the original section fee and explicitly retained credit-rate charges. */
    public function courseCharges(EntityId $enrollment): array
    {
        $ids = $this->registrationCharges[$enrollment->value] ?? [];
        if (isset($this->operations[$enrollment->value])) {
            $ids[] = $enrollment->value;
        }
        return array_map(static fn(string $id): EntityId => new EntityId($id), $ids);
    }

    public function hasWithdrawalCredits(EntityId $enrollment): bool
    {
        foreach ($this->withdrawalCredits as $operation => $source) {
            if ($source === $enrollment->value && !isset($this->reversedOperations[$operation])) {
                return true;
            }
        }
        return false;
    }

    /** @return array{registration_price?:array{enrollment_id:string,rule_id:string,name:string,credits_milli:int,rate_minor:int,currency:string,rounding:string}} */
    private function registrationLinks(string $id): array
    {
        return isset($this->registrationPrices[$id])
        ? ['registration_price' => $this->registrationPrices[$id]->values()]
        : [];
    }

    /** @var array<string,string> */
    private array $chargeSources = [];

    /** @return array<string,string> */
    private function chargeSource(string $operation): array
    {
        $source = isset($this->chargeSources[$operation]) ? ChargeSource::from($this->chargeSources[$operation]) : null;
        return $source === null ? [] : ['charge_source' => $source->value, 'charge_source_label' => $source->label()];
    }

    private array $captureStates = [];
    private array $checkoutOrigins = [];
    private array $invoiceCharges = [];
    private array $aidReceipts = [];
    /** @var array<string, string> */
    private array $aidReturnEvents = [];
    /** @var array<string, \Domain\Aid\ValueObject\PellReceipt> */
    private array $pellReceipts = [];
    private array $pellCashReceipts = [];

    public function captures(): array
    {
        return $this->captureStates;
    }

    public function reserveCapture(array $plan, ?array $checkout = null): void
    {
        $old = $this->captureStates[$plan['payment_id']] ?? null;
        if ($old !== null) {
            if ($old['plan'] !== $plan) {
                throw new DomainException('This payment already has a different capture plan.');
            }
            return;
        }
        \Domain\Payments\ValueObject\CaptureState::reserve(
            $this->captureStates,
            $plan,
            $this->balance->minor,
            $this->balance->currency
        );
        $this->recordThat(\Domain\Finance\Event\AccountPaymentCaptureWasReserved::occur(
            $this->aggregateId(),
            $plan,
            [Metadata::AGGREGATE_TYPE => 'student_account']
                + ($checkout === null ? [] : ['payment_checkout' => $checkout])
        ));
    }

    public function captureProgress(array $progress): void
    {
        $old = $this->captureStates[$progress['payment_id']] ?? throw new DomainException('Unknown capture.');
        if ($old['state'] === $progress['state'] && $old['received_minor'] === $progress['received_minor']) {
            if (isset($progress['intent']) && ($old['intent'] ?? null) !== $progress['intent']) {
                throw new DomainException(trans('The bank payment intent changed.'));
            }
            return;
        }
        \Domain\Payments\ValueObject\CaptureState::advance($this->captureStates, $progress);
        $this->recordThat(\Domain\Finance\Event\AccountPaymentCaptureProgressWasRecorded::occur(
            $this->aggregateId(),
            $progress,
            [Metadata::AGGREGATE_TYPE => 'student_account']
        ));
        if ($progress['state'] === 'paid') {
            $plan = $old['plan'];
            $this->post(
                new EntityId($plan['payment_id']),
                EntryType::Payment,
                new Money($progress['received_minor'], $plan['currency']),
                new EntityId($plan['owner_id']),
                gatewayReceipt: new \Domain\Finance\ValueObject\GatewayReceipt($plan['receipt'])
            );
        } elseif ($progress['state'] === 'returned') {
            $this->reverse(new EntityId($old['plan']['payment_id']), new EntityId($old['plan']['owner_id']));
        }
    }

    public function assertCaptureBudget(): void
    {
        \Domain\Payments\ValueObject\CaptureState::assertBudget($this->captureStates, $this->balance->minor);
        foreach ($this->captureStates as $id => $state) {
            if (!in_array($state['state'], ['paid', 'returned', 'return_review', 'return_pending'], true)) {
                continue;
            }
            $entry = $this->operations[$id] ?? null;
            if (
                $entry === null || $entry['type'] !== 'payment' || $entry['minor'] !== $state['received_minor']
                || ($this->gatewayReceipts[$id] ?? null)?->values() !== $state['plan']['receipt']
                || ($state['state'] === 'returned' && !isset($this->reversedOperations[$id]))
            ) {
                throw new DomainException('The capture completion is missing its exact financial receipt.');
            }
        }
    }

    /** Do not use a receipt's apparent credit while its verified bank return awaits financial posting. */
    private function assertBankReturnsPosted(?EntityId $reversal = null): void
    {
        if ($reversal !== null && ($this->captureStates[$reversal->value]['state'] ?? null) === 'returned') {
            return;
        }
        if (array_any($this->captureStates, static fn(array $s): bool => $s['state'] === 'return_pending')) {
            throw new \Domain\Payments\Exception\CapturePendingException();
        }
    }

    protected function whenAccountPaymentCaptureWasReserved(
        \Domain\Finance\Event\AccountPaymentCaptureWasReserved $event,
    ): void {
        $ref = $event->metadata()['payment_checkout'] ?? null;
        if ($ref !== null) {
            \Domain\Payments\ValueObject\PayerSchema::reference($ref);
            if (
                $ref['payment_id'] !== $event->payload()['payment_id']
                || $ref['account_id'] !== (string) $this->aggregateId()
                || $ref['owner_id'] !== $event->payload()['owner_id']
            ) {
                throw new DomainException('The checkout reference does not match its captured account.');
            }
            $this->checkoutOrigins[$ref['payment_id']] = $ref['origin'];
        }

        $this->captureStates = \Domain\Payments\ValueObject\CaptureState::reserve(
            $this->captureStates,
            $event->payload(),
            $this->balance->minor,
            $this->balance->currency
        );
    }

    protected function whenAccountPaymentCaptureProgressWasRecorded(
        \Domain\Finance\Event\AccountPaymentCaptureProgressWasRecorded $event,
    ): void {
        $this->captureStates = \Domain\Payments\ValueObject\CaptureState::advance(
            $this->captureStates,
            $event->payload()
        );
    }

    public static function open(AccountId $id, EntityId $studentId, EntityId $termId, string $currency): self
    {
        $money = new Money(0, $currency);
        $account = self::root($id);
        $account->recordThat(
            StudentAccountWasOpened::occur(
                $id,
                [
                    "student_id" => $studentId->value,
                    "term_id" => $termId->value,
                    "currency" => $money->currency,
                ],
                [Metadata::AGGREGATE_TYPE => "student_account"],
            ),
        );

        return $account;
    }

    public function studentId(): EntityId
    {
        return $this->studentId;
    }

    public function termId(): EntityId
    {
        return $this->termId;
    }

    /** Positive is owed to the institution; negative is available credit. */
    public function balance(): Money
    {
        return $this->balance;
    }

    /** Includes retained original and replacement postings, even after reversal. */
    public function entryCount(): int
    {
        return count($this->operations);
    }

    /** @return list<AccountEntry> */
    public function entries(): array
    {
        $entries = [];
        foreach ($this->operations as $id => $entry) {
            $flags =
            ["reversed" => isset($this->reversedOperations[$id])] +
            $this->correctionLinks($id) +
            $this->chargeLinks($id) +
            $this->refundLinks($id) + $this->registrationLinks($id) + $this->chargeSource($id)
            + (isset($this->checkoutOrigins[$id]) ? ['payment_origin' => $this->checkoutOrigins[$id]] : [])
            + (isset($this->aidReceipts[$id])
                ? ['aid_package_id' => $this->aidReceipts[$id]->facts['package_id']] : [])
            + $this->pellCreditLinks($id)
            + $this->cashLinks($id);
            $entries[] = ["operation_id" => $id] + $entry + $flags;
        }

        return $entries;
    }

    public function matchesAidPosting(\Domain\Aid\ValueObject\AidReceipt $receipt, ?EntityId $returnEvent): bool
    {
        $operation = $receipt->operation()->value;
        $saved = $this->aidReceipts[$operation] ?? null;
        return $saved !== null
        && LedgerSchema::hash($saved->facts) === LedgerSchema::hash($receipt->facts)
        && isset($this->reversedOperations[$operation]) === ($returnEvent !== null)
        && ($this->aidReturnEvents[$operation] ?? null) === $returnEvent?->value;
    }

    /** @return AccountEntry|null */
    public function entry(EntityId $operation): ?array
    {
        $entry = $this->operations[$operation->value] ?? null;
        if ($entry === null) {
            return null;
        }
        return ["operation_id" => $operation->value] +
        $entry + ["reversed" => isset($this->reversedOperations[$operation->value])] +
        $this->correctionLinks($operation->value) +
        $this->chargeLinks($operation->value) +
        $this->refundLinks($operation->value) +
        $this->registrationLinks($operation->value) + $this->chargeSource($operation->value)
        + (isset($this->aidReceipts[$operation->value])
                ? ['aid_package_id' => $this->aidReceipts[$operation->value]->facts['package_id']] : [])
        + $this->pellCreditLinks($operation->value)
        + $this->cashLinks($operation->value);
    }

    private function cashLinks(string $id): array
    {
        $receipt = $this->pellCashReceipts[$id] ?? null;
        if ($receipt === null) {
            return [];
        }
        $p = $receipt->facts;
        if ($p['kind'] === 'return_program') {
            return ['pell_program_return_id' => $p['movement_id'], 'pell_cash_payment_id' => $p['payment_id'],
                'pell_award_id' => $p['award_id']];
        }
        if (in_array($p['kind'], ['restore', 'void_check'], true)) {
            return [$receipt->marker() => $p['movement_id'], 'pell_cash_payment_id' => $p['payment_id'],
                'pell_award_id' => $p['award_id']];
        }
        $restored = 0;
        foreach ($this->pellCashReceipts as $other) {
            if (
                in_array($other->facts['kind'], ['restore', 'void_check'], true) &&
                $other->facts['payment_id'] === $p['payment_id']
            ) {
                $restored += $other->facts['minor'];
            }
        }
        return ['pell_cash_payment_id' => $p['payment_id'], 'pell_award_id' => $p['award_id'],
            'returned_minor' => $restored];
    }

    private function pellCreditLinks(string $id): array
    {
        $original = $this->pellReceipts[$id] ?? null;
        if ($original === null) {
            return [];
        }
        $returned = 0;
        foreach ($this->pellCashReceipts as $receipt) {
            if ($receipt->facts['kind'] !== 'return_program') {
                continue;
            }
            foreach ($receipt->facts['credit_allocations'] as $r) {
                if (\Domain\Aid\ValueObject\PellReceipt::forAction(new EntityId($r['id']))->value === $id) {
                    $returned += $r['amount_minor'];
                }
            }
        }
        return ['pell_award_id' => $original->facts['award_id'], 'pell_returned_minor' => $returned];
    }

    public function post(
        EntityId $operationId,
        EntryType $type,
        Money $amount,
        EntityId $actorId,
        bool $staffRecorded = false,
        ?string $reviewHash = null,
        #[\SensitiveParameter] ?PaymentDetails $paymentDetails = null,
        ?RefundAllocation $allocation = null,
        ?RegistrationPrice $registrationPrice = null,
        ?ChargeSource $chargeSource = null,
        ?\Domain\Finance\ValueObject\GatewayReceipt $gatewayReceipt = null,
        ?\Domain\Tuition\ValueObject\InvoiceCharge $invoiceCharge = null,
        ?\Domain\Aid\ValueObject\AidReceipt $aidReceipt = null,
        ?\Domain\Aid\ValueObject\PellReceipt $pellReceipt = null,
        ?\Domain\Aid\ValueObject\PellCashReceipt $pellCashReceipt = null,
    ): void {
        if (
            $pellCashReceipt !== null && ($type !== $pellCashReceipt->type() || $staffRecorded ||
            $pellReceipt !== null || $aidReceipt !== null || $gatewayReceipt !== null || $paymentDetails !== null ||
            $allocation !== null || $registrationPrice !== null || $invoiceCharge !== null || $chargeSource !== null ||
            $pellCashReceipt->operation()->value !== $operationId->value)
        ) {
            throw new DomainException(trans('Retain the exact actual recipient cash source.'));
        }
        if (
            $pellReceipt !== null && ($type !== EntryType::Payment || $staffRecorded || $aidReceipt !== null ||
            $gatewayReceipt !== null || $paymentDetails !== null || $allocation !== null ||
            $registrationPrice !== null || $invoiceCharge !== null || $chargeSource !== null ||
            $pellReceipt->operation()->value !== $operationId->value ||
            $pellReceipt->facts['account_id'] !== (string) $this->aggregateId() ||
            $pellReceipt->facts['minor'] !== $amount->minor || $pellReceipt->facts['currency'] !== $amount->currency)
        ) {
            throw new DomainException(trans('Retain the exact approved Pell account-credit source.'));
        }
        if (
            $aidReceipt !== null && ($type !== EntryType::Payment || $staffRecorded || $gatewayReceipt !== null ||
            $paymentDetails !== null || $aidReceipt->operation()->value !== $operationId->value ||
            $aidReceipt->facts['minor'] !== $amount->minor || $aidReceipt->facts['currency'] !== $amount->currency)
        ) {
            throw new DomainException(trans('Retain the exact institutional aid source.'));
        }
        if (
            $gatewayReceipt !== null && ($type !== EntryType::Payment || $staffRecorded
            || $gatewayReceipt->values()['asset']['currency'] !== $amount->currency)
        ) {
            throw new DomainException('Gateway assignment belongs to its exact provider payment.');
        }
        if (
            isset($this->captureStates[$operationId->value])
            && ($gatewayReceipt === null || $this->captureStates[$operationId->value]['state'] !== 'paid')
        ) {
            throw new DomainException('This identifier belongs to a protected online payment capture.');
        }
        $chargeSource ??= $staffRecorded && $type === EntryType::Charge ? ChargeSource::Manual : null;
        $chargeSource?->validate($type->value, $staffRecorded, $registrationPrice !== null);
        if (
            $registrationPrice !== null && ($type !== EntryType::Charge || $staffRecorded
            || ($registrationPrice->amount != $amount && $invoiceCharge === null))
        ) {
            throw new DomainException('Registration pricing belongs to its exact automatic charge.');
        }
        if (
            $invoiceCharge !== null && ($type !== EntryType::Charge || $staffRecorded
            || $invoiceCharge->values()['line']['minor'] !== $amount->minor
            || $invoiceCharge->values()['currency'] !== $amount->currency
            || $invoiceCharge->values()['line']['price'] !== $registrationPrice?->values()
            || \Domain\Tuition\ValueObject\InvoiceCharge::operation(
                $invoiceCharge->values()['invoice_id'],
                $invoiceCharge->values()['line']
            )->value !== $operationId->value)
        ) {
            throw new DomainException('Retain the exact issued invoice charge.');
        }
        if ($type === EntryType::ChargeCredit) {
            throw new DomainException("A charge credit requires its original charge and a reviewed instruction.");
        }
        if ($amount->minor <= 0 || $amount->currency !== $this->balance->currency) {
            throw new DomainException("A positive amount in the account currency is required.");
        }
        if ($allocation !== null && ($type !== EntryType::Refund || !$staffRecorded)) {
            throw new DomainException("A payment link belongs to a staff-recorded refund.");
        }
        $paymentDetails = $paymentDetails?->isEmpty() ? null : $paymentDetails;
        if ($paymentDetails !== null && (!$staffRecorded || $type === EntryType::Charge)) {
            throw new DomainException("Receipt details belong to staff-recorded payments or refunds.");
        }
        if (isset($this->paymentDetailsReceipts[$operationId->value])) {
            throw new DomainException("The operation identifier already belongs to a receipt correction.");
        }
        $entry = ["type" => $type->value, "minor" => $amount->minor, "currency" => $amount->currency];
        if (isset($this->operations[$operationId->value])) {
            if (
                $this->operations[$operationId->value] !== $entry ||
                ($this->aidReceipts[$operationId->value] ?? null)?->facts !== $aidReceipt?->facts ||
                ($this->pellReceipts[$operationId->value] ?? null)?->facts !== $pellReceipt?->facts ||
                ($this->pellCashReceipts[$operationId->value] ?? null)?->facts !== $pellCashReceipt?->facts ||
                ($this->invoiceCharges[$operationId->value] ?? null)?->values() !== $invoiceCharge?->values() ||
                ($this->gatewayReceipts[$operationId->value] ?? null)?->values() !== $gatewayReceipt?->values() ||
                ($this->openingPaymentDetails[$operationId->value] ?? null)?->values() !==
                    $paymentDetails?->values() ||
                ($this->refundAllocations[$operationId->value] ?? null)?->values() !== $allocation?->values() ||
                ($this->registrationPrices[$operationId->value] ?? null)?->values() !== $registrationPrice?->values() ||
                (isset($this->chargeSources[$operationId->value]) &&
                    $this->chargeSources[$operationId->value] !== $chargeSource?->value)
            ) {
                throw new DomainException("The operation identifier has already been used.");
            }
            return;
        }
        if ($reviewHash !== null && (!$staffRecorded || preg_match('/^[a-f0-9]{64}$/D', $reviewHash) !== 1)) {
            throw new DomainException("A reviewed staff posting requires a valid instruction hash.");
        }
        $this->postingBalance($type, $amount, $allocation, $pellCashReceipt);
        $this->recordThat(
            AccountEntryWasPosted::occur(
                $this->aggregateId(),
                $entry + [
                    "operation_id" => $operationId->value,
                    "actor_id" => $actorId->value,
                ],
                [Metadata::AGGREGATE_TYPE => "student_account"] +
                    ($staffRecorded ? ["staff_recorded" => true] : []) +
                    ($reviewHash === null ? [] : ["review_hash" => $reviewHash]) +
                    ($paymentDetails === null ? [] : ["payment_details" => $paymentDetails->values()]) +
                    ($allocation === null ? [] : ["refund_allocations" => $allocation->values()]) +
                    ($registrationPrice === null ? [] : ["registration_price" => $registrationPrice->values()]) +
                    ($chargeSource === null ? [] : ['charge_source' => $chargeSource->value]) +
                    ($gatewayReceipt === null ? [] : ['gateway_receipt' => $gatewayReceipt->values()]) +
                    ($invoiceCharge === null ? [] : ['invoice_charge' => $invoiceCharge->values()]) +
                    ($aidReceipt === null ? [] : ['aid_receipt' => $aidReceipt->facts]) +
                    ($pellReceipt === null ? [] : ['pell_receipt' => $pellReceipt->facts]) +
                    ($pellCashReceipt === null ? [] : ['pell_cash_receipt' => $pellCashReceipt->facts]),
            ),
        );
    }

    public function postingBalance(
        EntryType $type,
        Money $amount,
        ?RefundAllocation $allocation = null,
        ?\Domain\Aid\ValueObject\PellCashReceipt $pellCashReceipt = null,
    ): Money {
        $this->assertBankReturnsPosted();
        if ($type === EntryType::ChargeCredit) {
            throw new DomainException("A charge credit requires its original charge and a reviewed instruction.");
        }
        if ($amount->minor <= 0 || $amount->currency !== $this->balance->currency) {
            throw new DomainException("A positive amount in the account currency is required.");
        }
        if (
            $pellCashReceipt !== null && ($type !== $pellCashReceipt->type() || $allocation !== null ||
            $pellCashReceipt->facts['account_id'] !== (string) $this->aggregateId() ||
            $pellCashReceipt->facts['minor'] !== $amount->minor ||
            $pellCashReceipt->facts['currency'] !== $amount->currency)
        ) {
            throw new DomainException(trans('Retain the exact protected recipient cash amount and account.'));
        }
        if ($pellCashReceipt !== null && in_array($pellCashReceipt->facts['kind'], ['restore', 'void_check'], true)) {
            $source = \Domain\Aid\ValueObject\PellCashPaymentRules::operation(
                new EntityId($pellCashReceipt->facts['payment_id'])
            )->value;
            $original = $this->pellCashReceipts[$source] ?? null;
            $returned = $this->cashLinks($source)['returned_minor'] ?? 0;
            if (
                $original === null || $original->facts['kind'] !== 'pay' ||
                $original->facts['award_id'] !== $pellCashReceipt->facts['award_id'] ||
                $original->facts['source_id'] !== $pellCashReceipt->facts['source_id'] ||
                $returned + $amount->minor > $original->facts['minor']
            ) {
                throw new DomainException(trans('Restore only the genuine outstanding original recipient payment.'));
            }
        }
        if ($pellCashReceipt?->facts['kind'] === 'return_program') {
            foreach ($pellCashReceipt->facts['credit_allocations'] as $row) {
                $id = \Domain\Aid\ValueObject\PellReceipt::forAction(new EntityId($row['id']))->value;
                $original = $this->pellReceipts[$id] ?? null;
                if (
                    $original === null || $original->facts['award_id'] !== $pellCashReceipt->facts['award_id'] ||
                    $original->facts['source_id'] !== $pellCashReceipt->facts['source_id'] ||
                    $original->facts['minor'] !== $row['original_minor'] ||
                    $original->facts['counterpart'] !== $row['counterpart'] ||
                    $this->pellCreditLinks($id)['pell_returned_minor'] + $row['amount_minor'] >
                        $row['original_minor']
                ) {
                    throw new DomainException(trans('Reduce only the remaining genuine protected Pell credit.'));
                }
            }
        }
        if ($pellCashReceipt === null && $type === EntryType::Refund && $amount->minor > -$this->balance->minor) {
            throw new DomainException("A refund cannot exceed available credit.");
        }
        if (
            $pellCashReceipt === null && $type === EntryType::Refund && $allocation === null && array_any(
                [...array_keys($this->aidReceipts), ...array_keys($this->pellReceipts)],
                fn(string $id): bool => !isset($this->reversedOperations[$id])
            )
        ) {
            throw new DomainException(trans(
                'Allocate ordinary refunds to non-aid receipts; resolve aid through its protected award workflow.'
            ));
        }
        if ($allocation !== null) {
            if ($type !== EntryType::Refund) {
                throw new DomainException("Payment allocations belong to a refund.");
            }
            $this->validateAllocation($allocation, $amount);
        }
        $delta = $type->balanceSign() * $amount->minor;
        return $this->balance->add(new Money($delta, $amount->currency));
    }

    /** @return PostingResult|null */
    public function postingResult(EntityId $operation, EntityId $actor, string $reviewHash): ?array
    {
        $receipt = $this->postingReceipts[$operation->value] ?? null;
        if ($receipt === null) {
            return null;
        }
        if ($receipt["actor"] !== $actor->value || !hash_equals($receipt["hash"], $reviewHash)) {
            throw new DomainException("This posting belongs to a different reviewed instruction.");
        }
        return $receipt["result"];
    }

    /** @return PostingResult */
    public function postReviewed(
        EntityId $operation,
        EntryType $type,
        Money $amount,
        EntityId $actor,
        string $reviewHash,
        #[\SensitiveParameter] ?PaymentDetails $paymentDetails = null,
        ?RefundAllocation $allocation = null,
    ): array {
        if (($accepted = $this->postingResult($operation, $actor, $reviewHash)) !== null) {
            return $accepted;
        }
        if ($this->entry($operation) !== null) {
            throw new DomainException("A reviewed posting cannot adopt an existing entry identity.");
        }
        $this->post(
            $operation,
            $type,
            $amount,
            $actor,
            staffRecorded: true,
            reviewHash: $reviewHash,
            paymentDetails: $paymentDetails,
            allocation: $allocation,
        );
        return $this->postingReceipts[$operation->value]["result"];
    }

    public function canRefundPayment(EntityId $payment): bool
    {
        return ($this->operations[$payment->value]["type"] ?? null) === EntryType::Payment->value &&
        !isset($this->reversedOperations[$payment->value]) &&
        $this->balance->minor < 0 &&
        $this->paymentRefundSummary($payment)["remaining_refundable_minor"] > 0;
    }

    /** Current totals follow the logical receipt across amount corrections, without changing recorded links.
     * @return array{linked_refund_minor:int,linked_refund_count:int,remaining_refundable_minor:int}
     */
    public function paymentRefundSummary(EntityId $payment): array
    {
        if (($this->operations[$payment->value]["type"] ?? null) !== EntryType::Payment->value) {
            throw new ValidationException([
                ["field" => "source_operation_id", "message" => "Choose a recorded payment."],
            ]);
        }
        $root = $this->receiptRoots[$payment->value];
        $totals = $this->refundTotals[$root] ?? ["minor" => 0, "count" => 0];
        $current = $this->activePaymentByReceipt[$root] ?? null;
        $received = $current === null ? 0 : $this->operations[$current]["minor"];
        return [
            "linked_refund_minor" => $totals["minor"],
            "linked_refund_count" => $totals["count"],
            "remaining_refundable_minor" =>
                $current !== $payment->value || isset($this->aidReceipts[$payment->value]) ||
                    isset($this->pellReceipts[$payment->value]) || isset($this->pellCashReceipts[$payment->value])
                    ? 0 : max(0, $received - $totals["minor"]),
        ];
    }

    public function unlinkedRefundMinor(): int
    {
        $minor = 0;
        foreach ($this->operations as $id => $entry) {
            if (
                $entry["type"] === EntryType::Refund->value &&
                !isset($this->reversedOperations[$id]) &&
                !isset($this->refundAllocations[$id])
            ) {
                $minor += $entry["minor"];
            }
        }
        return $minor;
    }

    /** @return array{refund_allocations?:list<array{payment_operation_id:string,amount_minor:int}>,linked_refund_minor?:int,
     *     linked_refund_count?:int,remaining_refundable_minor?:int} */
    private function refundLinks(string $id): array
    {
        if ($this->operations[$id]["type"] === EntryType::Payment->value) {
            return $this->paymentRefundSummary(new EntityId($id));
        }
        return isset($this->refundAllocations[$id])
        ? ["refund_allocations" => $this->refundAllocations[$id]->values()]
        : [];
    }

    /** Derive only from accepted refund facts. Caller controls the corresponding active/reversed state. */
    private function changeRefundTotals(string $refund, int $sign): void
    {
        foreach (($this->refundAllocations[$refund] ?? null)?->values() ?? [] as $payment) {
            $root = $this->receiptRoots[$payment["payment_operation_id"]];
            $totals = $this->refundTotals[$root] ?? ["minor" => 0, "count" => 0];
            $this->refundTotals[$root] = [
                "minor" => $totals["minor"] + $sign * $payment["amount_minor"],
                "count" => $totals["count"] + $sign,
            ];
        }
    }

    /** Existing shares may be retained or reduced even after a payment is corrected or reversed. */
    private function validateAllocation(
        RefundAllocation $allocation,
        Money $amount,
        ?EntityId $original = null,
    ): void {
        if ($allocation->totalMinor() !== $amount->minor) {
            throw new ValidationException([
                [
                    "field" => "refund_allocations",
                    "message" => "Payment allocations must equal the full refund amount.",
                ],
            ]);
        }
        $previous = [];
        foreach (($this->refundAllocations[$original->value ?? ""] ?? null)?->values() ?? [] as $payment) {
            $previous[$this->receiptRoots[$payment["payment_operation_id"]]] = $payment["amount_minor"];
        }
        $seen = [];
        foreach ($allocation->values() as $payment) {
            $id = $payment["payment_operation_id"];
            $entry = $this->operations[$id] ?? null;
            if (isset($this->pellReceipts[$id]) || isset($this->pellCashReceipts[$id])) {
                throw new DomainException(trans(
                    'Resolve Pell cash or program returns through its protected award workflow.'
                ));
            }
            if (isset($this->aidReceipts[$id])) {
                throw new DomainException(trans(
                    'Return institutional aid through its original package.'
                ));
            }
            if ($entry === null || $entry["type"] !== EntryType::Payment->value) {
                throw new ValidationException([
                    [
                        "field" => "refund_allocations",
                        "message" => "Choose recorded payments from this account.",
                    ],
                ]);
            }
            $root = $this->receiptRoots[$id];
            if (isset($seen[$root])) {
                throw new ValidationException([
                    [
                        "field" => "refund_allocations",
                        "message" => "Use each payment receipt only once, including its corrections.",
                    ],
                ]);
            }
            $seen[$root] = true;
            $oldMinor = $previous[$root] ?? 0;
            $current = $this->activePaymentByReceipt[$root] ?? null;
            $received = $current === null ? 0 : $this->operations[$current]["minor"];
            $other = ($this->refundTotals[$root]["minor"] ?? 0) - $oldMinor;
            if (
                $payment["amount_minor"] > $oldMinor &&
                ($current === null ||
                    ($oldMinor === 0 && $current !== $id) ||
                    $payment["amount_minor"] > max(0, $received - $other))
            ) {
                throw new ValidationException([
                    [
                        "field" => "refund_allocations",
                        "message" => "An allocation cannot exceed its posted payment less other linked refunds.",
                    ],
                ]);
            }
        }
    }

    /** @return ReversalResult|null */
    public function reversalResult(EntityId $operation, EntityId $actor, string $hash): ?array
    {
        $receipt = $this->reversalReceipts[$operation->value] ?? null;
        if ($receipt === null) {
            return null;
        }
        if ($receipt["actor"] !== $actor->value || !hash_equals($receipt["hash"], $hash)) {
            throw new DomainException("This reversal belongs to a different reviewed instruction.");
        }
        return $receipt["result"];
    }

    /** @return ReversalResult */
    public function reverseReviewed(EntityId $operation, EntityId $actor, string $hash): array
    {
        if (($accepted = $this->reversalResult($operation, $actor, $hash)) !== null) {
            return $accepted;
        }
        $this->reversalBalance($operation);
        $this->reverse($operation, $actor, $hash);
        return $this->reversalReceipts[$operation->value]["result"];
    }

    public function reversalBalance(EntityId $operation, bool $aidReturn = false): Money
    {
        if (isset($this->pellReceipts[$operation->value]) || isset($this->pellCashReceipts[$operation->value])) {
            throw new DomainException(trans(
                'Resolve Pell corrections and returns through its protected award workflow.'
            ));
        }
        $this->assertBankReturnsPosted($operation);
        if (isset($this->aidReceipts[$operation->value]) && !$aidReturn) {
            throw new DomainException(trans(
                'Return institutional aid through its original package.'
            ));
        }
        $entry = $this->entry($operation);
        if ($entry === null || $entry["reversed"]) {
            throw new ValidationException([
                [
                    "field" => "source_operation_id",
                    "message" => "Choose a currently posted entry. A reversed entry remains in history.",
                ],
            ]);
        }
        $delta =
        -EntryType::from($entry["type"])->balanceSign() * $entry["minor"] +
        ($entry["credited_minor"] ?? 0);
        $minor = $this->balance->minor + $delta;
        if ($minor < -Money::MAX_MINOR || $minor > Money::MAX_MINOR) {
            throw new ValidationException([
                [
                    "field" => "source_operation_id",
                    "message" => "The reversed balance exceeds the supported account limit.",
                ],
            ]);
        }
        return new Money($minor, $entry["currency"]);
    }

    public function reverse(
        EntityId $operationId,
        EntityId $actorId,
        ?string $reviewHash = null,
        ?EntityId $aidReturn = null,
    ): void {
        if (isset($this->reversedOperations[$operationId->value])) {
            return;
        }
        if ($reviewHash !== null && preg_match('/^[a-f0-9]{64}$/D', $reviewHash) !== 1) {
            throw new DomainException("A reviewed reversal requires a valid instruction hash.");
        }
        if (($aidReturn !== null) !== isset($this->aidReceipts[$operationId->value])) {
            throw new DomainException(trans('Retain the original aid return source.'));
        }
        $this->reversalBalance($operationId, $aidReturn !== null);
        $credits = $this->activeChargeCredits($operationId->value);
        $this->recordThat(
            AccountEntryWasReversed::occur(
                $this->aggregateId(),
                ["operation_id" => $operationId->value, "actor_id" => $actorId->value],
                [Metadata::AGGREGATE_TYPE => "student_account"] +
                    ($reviewHash === null ? [] : ["review_hash" => $reviewHash]) +
                    ($credits === [] ? [] : ["reversed_credit_ids" => $credits]) +
                    ($aidReturn === null ? [] : ['aid_return' => $aidReturn->value]),
            ),
        );
    }

    public function canCreditCharge(EntityId $source): bool
    {
        return ($this->operations[$source->value]["type"] ?? null) === EntryType::Charge->value &&
        !isset($this->reversedOperations[$source->value]) &&
        $this->chargeCreditSummary($source->value)["remaining_charge_minor"] > 0;
    }

    /** @return array{credited_minor:int,remaining_charge_minor:int,linked_credit_count:int} */
    private function chargeCreditSummary(string $source): array
    {
        $total = 0;
        $credits = $this->activeChargeCredits($source);
        foreach ($credits as $id) {
            $total += $this->operations[$id]["minor"];
        }
        return [
            "credited_minor" => $total,
            "remaining_charge_minor" => isset($this->reversedOperations[$source])
                ? 0
                : $this->operations[$source]["minor"] - $total,
            "linked_credit_count" => count($credits),
        ];
    }

    /** @return list<string> */
    private function activeChargeCredits(string $source): array
    {
        return array_values(
            array_filter(
                $this->creditsByCharge[$source] ?? [],
                fn(string $id): bool => !isset($this->reversedOperations[$id]),
            ),
        );
    }

    /** @return array{source_operation_id?:string,credited_minor?:int,remaining_charge_minor?:int,
     *     linked_credit_count?:int,reversed_with_operation_id?:string} */
    private function chargeLinks(string $id): array
    {
        $links = [];
        if (isset($this->chargeCreditSources[$id])) {
            $links["source_operation_id"] = $this->chargeCreditSources[$id];
        }
        if (isset($this->reversedWith[$id])) {
            $links["reversed_with_operation_id"] = $this->reversedWith[$id];
        }
        if ($this->operations[$id]["type"] === EntryType::Charge->value) {
            $links += $this->chargeCreditSummary($id);
        }
        return $links;
    }

    public function creditBalance(EntityId $source, Money $amount): Money
    {
        $this->assertBankReturnsPosted();
        if (!$this->canCreditCharge($source)) {
            throw new ValidationException([
                [
                    "field" => "source_operation_id",
                    "message" => "Choose a posted charge with an amount still available to credit.",
                ],
            ]);
        }
        $entry = $this->operations[$source->value];
        if (
            $amount->minor < 1 ||
            $amount->currency !== $entry["currency"] ||
            $amount->minor > $this->chargeCreditSummary($source->value)["remaining_charge_minor"]
        ) {
            throw new ValidationException([
                [
                    "field" => "amount_minor",
                    "message" =>
                        "Enter a positive credit no greater than the remaining charge, in its original currency.",
                ],
            ]);
        }
        $minor = $this->balance->minor - $amount->minor;
        if ($minor < -Money::MAX_MINOR) {
            throw new ValidationException([
                [
                    "field" => "amount_minor",
                    "message" => "The credited balance exceeds the supported account limit.",
                ],
            ]);
        }
        return new Money($minor, $amount->currency);
    }

    /** @return LinkedEntryResult|null */
    public function chargeCreditResult(EntityId $operation, EntityId $actor, string $hash): ?array
    {
        $receipt = $this->chargeCreditReceipts[$operation->value] ?? null;
        if ($receipt === null) {
            return null;
        }
        if ($receipt["actor"] !== $actor->value || !hash_equals($receipt["hash"], $hash)) {
            throw new DomainException("This charge credit belongs to a different reviewed instruction.");
        }
        return $receipt["result"];
    }

    /** @return LinkedEntryResult */
    public function creditCharge(
        EntityId $source,
        EntityId $operation,
        Money $amount,
        EntityId $actor,
        string $hash,
        ?\Domain\Finance\ValueObject\WithdrawalCreditBasis $withdrawal = null,
        ?\Domain\Tuition\ValueObject\RefundCredit $refund = null,
    ): array {
        if (($accepted = $this->chargeCreditResult($operation, $actor, $hash)) !== null) {
            return $accepted;
        }
        $this->creditBalance($source, $amount);
        if (
            $refund !== null && ($withdrawal !== null || $refund->facts['source_id'] !== $source->value
            || $refund->facts['minor'] !== $amount->minor)
        ) {
            throw new DomainException('Retain the exact refund credit.');
        }
        if (
            isset($this->operations[$operation->value]) ||
            isset($this->paymentDetailsReceipts[$operation->value]) ||
            preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1
        ) {
            throw new DomainException("A new charge credit identity and reviewed instruction are required.");
        }
        $this->recordThat(
            AccountChargeWasCredited::occur(
                $this->aggregateId(),
                [
                    "source_operation_id" => $source->value,
                    "operation_id" => $operation->value,
                    "minor" => $amount->minor,
                    "currency" => $amount->currency,
                    "actor_id" => $actor->value,
                    "review_hash" => $hash,
                ],
                [Metadata::AGGREGATE_TYPE => "student_account"] +
                    ($withdrawal === null ? [] : ['withdrawal_credit' => $withdrawal->facts])
                    + ($refund === null ? [] : ['tuition_refund_credit' => $refund->facts]),
            ),
        );
        return $this->chargeCreditReceipts[$operation->value]["result"];
    }

    protected function whenAccountChargeWasCredited(AccountChargeWasCredited $event): void
    {
        $p = $event->payload();
        $source = new EntityId($p["source_operation_id"]);
        $amount = new Money($p["minor"], $p["currency"]);
        $balance = $this->creditBalance($source, $amount);
        if (($refundFacts = $event->metaParam('tuition_refund_credit', null)) !== null) {
            $refund = new \Domain\Tuition\ValueObject\RefundCredit($refundFacts);
            if ($refundFacts['source_id'] !== $source->value || $refundFacts['minor'] !== $amount->minor) {
                throw new DomainException('The refund credit does not match its source.');
            }
            $this->withdrawalCredits[$p['operation_id']] = $refundFacts['enrollment_id'];
        }
        if (($facts = $event->metaParam('withdrawal_credit', null)) !== null) {
            $basis = new \Domain\Finance\ValueObject\WithdrawalCreditBasis($facts);
            $sources = array_map(
                static fn (EntityId $id): string => $id->value,
                $this->courseCharges(new EntityId($facts['enrollment_id']))
            );
            if (
                !in_array($source->value, $sources, true) ||
                $facts['original_minor'] !== $this->operations[$source->value]['minor'] ||
                $facts['credited_before_minor'] !== $this->chargeCreditSummary($source->value)['credited_minor'] ||
                $basis->amount() !== $amount->minor
            ) {
                throw new DomainException('Withdrawal credits must match their original registration-charge evidence.');
            }
            $this->withdrawalCredits[$p['operation_id']] = $facts['enrollment_id'];
        }
        if (
            isset($this->operations[$p["operation_id"]]) ||
            isset($this->paymentDetailsReceipts[$p["operation_id"]])
        ) {
            throw new DomainException("The recorded charge credit reuses an earlier instruction identity.");
        }
        $this->operations[$p["operation_id"]] = [
            "type" => EntryType::ChargeCredit->value,
            "minor" => $amount->minor,
            "currency" => $amount->currency,
        ];
        if (isset($this->chargeSources[$source->value])) {
            $this->chargeSources[$p['operation_id']] = $this->chargeSources[$source->value];
        }
        $this->chargeCreditSources[$p["operation_id"]] = $source->value;
        $this->creditsByCharge[$source->value][] = $p["operation_id"];
        $this->balance = $balance;
        $this->chargeCreditReceipts[$p["operation_id"]] = [
            "actor" => $p["actor_id"],
            "hash" => $p["review_hash"],
            "result" => [
                "status" => "credited",
                "operation_id" => $p["operation_id"],
                "source_operation_id" => $source->value,
                "balance_minor" => $balance->minor,
                "position" => $event->playhead(),
            ],
        ];
    }

    public function canCorrectAmount(EntityId $source): bool
    {
        return isset($this->staffRecorded[$source->value]) &&
        !isset($this->reversedOperations[$source->value]) &&
        $this->activeChargeCredits($source->value) === [];
    }

    public function correctedBalance(EntityId $source, Money $amount, ?RefundAllocation $allocation): Money
    {
        $this->assertBankReturnsPosted();
        if (!$this->canCorrectAmount($source)) {
            throw new ValidationException([
                [
                    "field" => "source_operation_id",
                    "message" =>
                        "Only an unreversed, explicitly staff-recorded entry without active charge credits " .
                        "can be corrected here.",
                ],
            ]);
        }
        $entry = $this->operations[$source->value];
        if (
            $amount->currency !== $entry["currency"] ||
            $amount->minor < 1 ||
            ($amount->minor === $entry["minor"] &&
                $allocation?->values() === ($this->refundAllocations[$source->value] ?? null)?->values())
        ) {
            throw new ValidationException([
                [
                    "field" => "amount_minor",
                    "message" => "Enter a different positive amount in the original currency.",
                ],
            ]);
        }
        $sign = $entry["type"] === EntryType::Payment->value ? -1 : 1;
        $minor = $this->balance->minor + $sign * ($amount->minor - $entry["minor"]);
        if ($minor < -Money::MAX_MINOR || $minor > Money::MAX_MINOR) {
            throw new ValidationException([
                [
                    "field" => "amount_minor",
                    "message" => "The corrected balance exceeds the supported account limit.",
                ],
            ]);
        }
        $balance = new Money($minor, $amount->currency);
        if (
            $entry["type"] === EntryType::Refund->value &&
            $amount->minor > $entry["minor"] &&
            $balance->minor > 0
        ) {
            throw new ValidationException([
                [
                    "field" => "amount_minor",
                    "message" => "The corrected refund cannot exceed available credit.",
                ],
            ]);
        }
        if ($allocation !== null) {
            if ($entry["type"] !== EntryType::Refund->value) {
                throw new DomainException("Payment allocations belong to a refund.");
            }
            $this->validateAllocation($allocation, $amount, $source);
        } elseif (isset($this->refundAllocations[$source->value])) {
            throw new ValidationException([
                [
                    "field" => "refund_allocations",
                    "message" => "Keep or correct the recorded payment allocations.",
                ],
            ]);
        }
        return $balance;
    }

    /** @return LinkedEntryResult|null */
    public function correctionResult(EntityId $operation, EntityId $actor, string $reviewHash): ?array
    {
        $receipt = $this->corrections[$operation->value] ?? null;
        if ($receipt === null) {
            return null;
        }
        if ($receipt["actor"] !== $actor->value || !hash_equals($receipt["hash"], $reviewHash)) {
            throw new DomainException("This correction belongs to a different reviewed instruction.");
        }
        return $receipt["result"];
    }

    /** @return LinkedEntryResult */
    public function correct(
        EntityId $source,
        EntityId $operation,
        Money $amount,
        EntityId $actor,
        string $reviewHash,
        ?RefundAllocation $allocation,
    ): array {
        if (($result = $this->correctionResult($operation, $actor, $reviewHash)) !== null) {
            return $result;
        }
        $this->correctedBalance($source, $amount, $allocation);
        if (isset($this->operations[$operation->value]) || preg_match('/^[a-f0-9]{64}$/D', $reviewHash) !== 1) {
            throw new DomainException("A new correction identity and reviewed instruction are required.");
        }
        $receiptDetails = $this->paymentDetails($source);
        $this->recordThat(
            AccountEntryWasCorrected::occur(
                $this->aggregateId(),
                [
                    "source_operation_id" => $source->value,
                    "operation_id" => $operation->value,
                    "minor" => $amount->minor,
                    "currency" => $amount->currency,
                    "actor_id" => $actor->value,
                    "review_hash" => $reviewHash,
                ],
                [Metadata::AGGREGATE_TYPE => "student_account"] +
                    ($receiptDetails === null ? [] : ["payment_details" => $receiptDetails->values()]) +
                    ($allocation === null ? [] : ["refund_allocations" => $allocation->values()]),
            ),
        );
        return $this->corrections[$operation->value]["result"];
    }

    public function canCorrectPaymentDetails(EntityId $entry): bool
    {
        return isset($this->staffRecorded[$entry->value]) &&
        in_array($this->operations[$entry->value]["type"], ["payment", "refund"], true);
    }

    public function paymentDetails(EntityId $entry): ?PaymentDetails
    {
        if (($this->pellCashReceipts[$entry->value] ?? null)?->facts['kind'] === 'void_check') {
            return new PaymentDetails(
                \Domain\Finance\Enum\PaymentMethod::Other,
                'PELL.CHECK.VOID.' . $this->pellCashReceipts[$entry->value]->facts['movement_id']
            );
        }
        if (($this->pellCashReceipts[$entry->value] ?? null)?->facts['kind'] === 'return_program') {
            return new PaymentDetails(
                \Domain\Finance\Enum\PaymentMethod::BankTransfer,
                'PELL.RETURN.' . $this->pellCashReceipts[$entry->value]->facts['movement_id']
            );
        }
        if (isset($this->pellReceipts[$entry->value])) {
            return new PaymentDetails(
                \Domain\Finance\Enum\PaymentMethod::Grant,
                'PELL.' . $this->pellReceipts[$entry->value]->facts['award_id']
            );
        }
        if (isset($this->aidReceipts[$entry->value])) {
            return new PaymentDetails(
                \Domain\Finance\Enum\PaymentMethod::Grant,
                'AID.' . $this->aidReceipts[$entry->value]->facts['package_id']
            );
        }
        $root = $this->receiptRoots[$entry->value] ?? null;
        return $root === null ? null : $this->paymentDetails[$root] ?? null;
    }

    /** Original and replacement operations sharing this receipt; no private receipt values.
     * @return list<string> */
    public function receiptOperations(EntityId $entry): array
    {
        $root = $this->receiptRoots[$entry->value] ?? null;
        return $root === null ? [] : array_keys(array_filter(
            $this->receiptRoots,
            static fn(string $candidate): bool => $candidate === $root
        ));
    }

    public function assertPaymentDetailsChange(
        EntityId $entry,
        #[\SensitiveParameter] PaymentDetails $details,
    ): void {
        if (!$this->canCorrectPaymentDetails($entry)) {
            throw new ValidationException([
                [
                    "field" => "source_operation_id",
                    "message" =>
                        "Only explicitly staff-recorded payments or refunds support receipt corrections.",
                ],
            ]);
        }
        if (($this->paymentDetails($entry) ?? new PaymentDetails())->values() === $details->values()) {
            throw new ValidationException([
                [
                    "field" => "payment_reference",
                    "message" => "Change the payment method or receipt reference before reviewing.",
                ],
            ]);
        }
    }

    /** @return PaymentDetailsResult|null */
    public function paymentDetailsResult(EntityId $operation, EntityId $actor, string $hash): ?array
    {
        $receipt = $this->paymentDetailsReceipts[$operation->value] ?? null;
        if ($receipt === null) {
            return null;
        }
        if ($receipt["actor"] !== $actor->value || !hash_equals($receipt["hash"], $hash)) {
            throw new DomainException("This receipt correction belongs to a different reviewed instruction.");
        }
        return $receipt["result"];
    }

    /** @return PaymentDetailsResult */
    public function changePaymentDetails(
        EntityId $entry,
        EntityId $operation,
        #[\SensitiveParameter] PaymentDetails $details,
        EntityId $actor,
        string $hash,
    ): array {
        if (($accepted = $this->paymentDetailsResult($operation, $actor, $hash)) !== null) {
            return $accepted;
        }
        $this->assertPaymentDetailsChange($entry, $details);
        if (
            isset($this->operations[$operation->value]) ||
            isset($this->paymentDetailsReceipts[$operation->value]) ||
            preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1
        ) {
            throw new DomainException("A new receipt correction identity and reviewed instruction are required.");
        }
        $this->recordThat(
            AccountPaymentDetailsWereChanged::occur(
                $this->aggregateId(),
                [
                    "operation_id" => $operation->value,
                    "entry_operation_id" => $entry->value,
                    "receipt_operation_id" => $this->receiptRoots[$entry->value],
                    "previous_details" => $this->paymentDetails($entry)?->values(),
                    "details" => $details->values(),
                    "actor_id" => $actor->value,
                    "review_hash" => $hash,
                ],
                [Metadata::AGGREGATE_TYPE => "student_account"],
            ),
        );
        return $this->paymentDetailsReceipts[$operation->value]["result"];
    }

    protected function whenAccountPaymentDetailsWereChanged(AccountPaymentDetailsWereChanged $event): void
    {
        $p = $event->payload();
        $entry = new EntityId($p["entry_operation_id"]);
        $details = PaymentDetails::fromRecorded($p["details"]);
        $this->assertPaymentDetailsChange($entry, $details);
        if (
            $p["receipt_operation_id"] !== $this->receiptRoots[$entry->value] ||
            $p["previous_details"] !== $this->paymentDetails($entry)?->values() ||
            isset($this->operations[$p["operation_id"]]) ||
            isset($this->paymentDetailsReceipts[$p["operation_id"]])
        ) {
            throw new DomainException("The recorded receipt correction does not match the preceding facts.");
        }
        $this->paymentDetails[$p["receipt_operation_id"]] = $details;
        $this->paymentDetailsReceipts[$p["operation_id"]] = [
            "actor" => $p["actor_id"],
            "hash" => $p["review_hash"],
            "result" => [
                "status" => "receipt_corrected",
                "operation_id" => $p["operation_id"],
                "entry_operation_id" => $entry->value,
                "balance_minor" => $this->balance->minor,
                "position" => $event->playhead(),
            ],
        ];
    }

    /** @return array{corrects_operation_id?:string,corrected_by_operation_id?:string} */
    private function correctionLinks(string $operation): array
    {
        $links = [];
        if (isset($this->corrections[$operation])) {
            $links["corrects_operation_id"] = $this->corrections[$operation]["result"]["source_operation_id"];
        }
        if (isset($this->correctedBy[$operation])) {
            $links["corrected_by_operation_id"] = $this->correctedBy[$operation];
        }
        return $links;
    }

    protected function whenAccountEntryWasCorrected(AccountEntryWasCorrected $event): void
    {
        $p = $event->payload();
        if (isset($this->operations[$p["operation_id"]])) {
            throw new DomainException("A correction cannot replace an existing entry identity.");
        }
        $source = new EntityId($p["source_operation_id"]);
        $amount = new Money($p["minor"], $p["currency"]);
        $allocation = isset($event->metadata()["refund_allocations"])
        ? new RefundAllocation($event->metadata()["refund_allocations"])
        : null;
        $balance = $this->correctedBalance($source, $amount, $allocation);
        $this->operations[$p["operation_id"]] = [
            "type" => $this->operations[$source->value]["type"],
            "minor" => $amount->minor,
            "currency" => $amount->currency,
        ];
        if (isset($this->chargeSources[$source->value])) {
            $this->chargeSources[$p['operation_id']] = $this->chargeSources[$source->value];
        }
        $this->receiptRoots[$p["operation_id"]] = $this->receiptRoots[$source->value];
        $this->changeRefundTotals($source->value, -1);
        if ($allocation !== null) {
            $this->refundAllocations[$p["operation_id"]] = $allocation;
            $this->changeRefundTotals($p["operation_id"], 1);
        }
        if ($this->operations[$source->value]["type"] === EntryType::Payment->value) {
            $this->activePaymentByReceipt[$this->receiptRoots[$source->value]] = $p["operation_id"];
        }
        $snapshot = $event->metadata()["payment_details"] ?? null;
        if (
            $snapshot !== null &&
            PaymentDetails::fromRecorded($snapshot)->values() !== $this->paymentDetails($source)?->values()
        ) {
            throw new DomainException("The corrected receipt snapshot does not match the preceding facts.");
        }
        if ($snapshot !== null) {
            $this->openingPaymentDetails[$p["operation_id"]] = PaymentDetails::fromRecorded($snapshot);
        }
        $this->balance = $balance;
        $this->staffRecorded[$p["operation_id"]] = true;
        $this->reversedOperations[$source->value] = true;
        $this->correctedBy[$source->value] = $p["operation_id"];
        $this->corrections[$p["operation_id"]] = [
            "actor" => $p["actor_id"],
            "hash" => $p["review_hash"],
            "result" => [
                "status" => "corrected",
                "operation_id" => $p["operation_id"],
                "source_operation_id" => $source->value,
                "balance_minor" => $balance->minor,
                "position" => $event->playhead(),
            ],
        ];
    }

    protected function whenAccountEntryWasReversed(AccountEntryWasReversed $event): void
    {
        $p = $event->payload();
        $operation = new EntityId($p["operation_id"]);
        $credits = $this->activeChargeCredits($operation->value);
        if (($event->metadata()["reversed_credit_ids"] ?? []) !== $credits) {
            throw new DomainException("The charge reversal does not retain its exact linked credit set.");
        }
        $aidReturn = $event->metadata()['aid_return'] ?? null;
        if (($aidReturn !== null) !== isset($this->aidReceipts[$operation->value])) {
            throw new DomainException(trans('The aid reversal must retain its source.'));
        }
        $this->balance = $this->reversalBalance($operation, $aidReturn !== null);
        if ($aidReturn !== null) {
            $this->aidReturnEvents[$operation->value] = $aidReturn;
        }
        foreach ($credits as $credit) {
            $this->reversedOperations[$credit] = true;
            $this->reversedWith[$credit] = $operation->value;
        }
        $this->reversedOperations[$operation->value] = true;
        if ($this->operations[$operation->value]["type"] === EntryType::Payment->value) {
            unset($this->activePaymentByReceipt[$this->receiptRoots[$operation->value]]);
        } elseif ($this->operations[$operation->value]["type"] === EntryType::Refund->value) {
            $this->changeRefundTotals($operation->value, -1);
        }
        if (isset($event->metadata()["review_hash"])) {
            $this->reversalReceipts[$operation->value] = [
                "actor" => $p["actor_id"],
                "hash" => $event->metadata()["review_hash"],
                "result" => [
                    "status" => "reversed",
                    "operation_id" => $operation->value,
                    "balance_minor" => $this->balance->minor,
                    "position" => $event->playhead(),
                ],
            ];
        }
    }

    protected function whenStudentAccountWasOpened(StudentAccountWasOpened $event): void
    {
        $this->studentId = new EntityId($event->payload()["student_id"]);
        $this->termId = new EntityId($event->payload()["term_id"]);
        $this->balance = new Money(0, $event->payload()["currency"]);
    }

    protected function whenAccountEntryWasPosted(AccountEntryWasPosted $event): void
    {
        $payload = $event->payload();
        if (isset($event->metadata()['pell_cash_receipt'])) {
            $receipt = new \Domain\Aid\ValueObject\PellCashReceipt($event->metadata()['pell_cash_receipt']);
            if (
                $payload['type'] !== $receipt->type()->value || ($event->metadata()['staff_recorded'] ?? false) ||
                isset($event->metadata()['pell_receipt']) || isset($event->metadata()['aid_receipt']) ||
                isset($event->metadata()['gateway_receipt']) || isset($event->metadata()['payment_details']) ||
                isset($event->metadata()['invoice_charge']) || isset($event->metadata()['refund_allocations']) ||
                $receipt->operation()->value !== $payload['operation_id']
            ) {
                throw new DomainException(trans('The cash source does not match its protected account payment.'));
            }
            $this->postingBalance(
                $receipt->type(),
                new Money($payload['minor'], $payload['currency']),
                pellCashReceipt: $receipt
            );
            $this->pellCashReceipts[$payload['operation_id']] = $receipt;
        }
        if (isset($event->metadata()['pell_receipt'])) {
            $receipt = new \Domain\Aid\ValueObject\PellReceipt($event->metadata()['pell_receipt']);
            if (
                $payload['type'] !== 'payment' || ($event->metadata()['staff_recorded'] ?? false) ||
                isset($event->metadata()['aid_receipt']) || isset($event->metadata()['gateway_receipt']) ||
                isset($event->metadata()['payment_details']) || isset($event->metadata()['invoice_charge']) ||
                $receipt->operation()->value !== $payload['operation_id'] ||
                $receipt->facts['account_id'] !== (string) $this->aggregateId() ||
                $receipt->facts['minor'] !== $payload['minor'] || $receipt->facts['currency'] !== $payload['currency']
            ) {
                throw new DomainException(trans('The Pell source does not match its actual account credit.'));
            }
            $this->pellReceipts[$payload['operation_id']] = $receipt;
        }
        if (isset($event->metadata()['aid_receipt'])) {
            $receipt = new \Domain\Aid\ValueObject\AidReceipt($event->metadata()['aid_receipt']);
            if (
                $payload['type'] !== 'payment' || ($event->metadata()['staff_recorded'] ?? false) ||
                isset($event->metadata()['gateway_receipt']) ||
                $receipt->operation()->value !== $payload['operation_id'] ||
                $receipt->facts['minor'] !== $payload['minor'] || $receipt->facts['currency'] !== $payload['currency']
            ) {
                throw new DomainException(trans(
                    'The aid receipt does not match its account posting.'
                ));
            }
            $this->aidReceipts[$payload['operation_id']] = $receipt;
        }
        if (isset($event->metadata()['invoice_charge'])) {
            $invoice = new \Domain\Tuition\ValueObject\InvoiceCharge($event->metadata()['invoice_charge']);
            if (
                $payload['type'] !== 'charge' || ($event->metadata()['staff_recorded'] ?? false)
                || $payload['minor'] !== $invoice->values()['line']['minor']
                || $payload['currency'] !== $invoice->values()['currency']
                || $invoice->values()['line']['price'] !== ($event->metadata()['registration_price'] ?? null)
                || \Domain\Tuition\ValueObject\InvoiceCharge::operation(
                    $invoice->values()['invoice_id'],
                    $invoice->values()['line']
                )->value !== $payload['operation_id']
            ) {
                throw new DomainException('The account charge does not match its invoice.');
            }
            $this->invoiceCharges[$payload['operation_id']] = $invoice;
        }
        if (isset($event->metadata()['gateway_receipt'])) {
            $receipt = new \Domain\Finance\ValueObject\GatewayReceipt($event->metadata()['gateway_receipt']);
            if (
                $payload['type'] !== 'payment' || ($event->metadata()['staff_recorded'] ?? false)
                || $receipt->values()['asset']['currency'] !== $payload['currency']
            ) {
                throw new DomainException('The retained gateway assignment does not match its payment.');
            }
            $this->gatewayReceipts[$payload['operation_id']] = $receipt;
        }
        if (array_key_exists('charge_source', $event->metadata())) {
            $source = ChargeSource::from($event->metadata()['charge_source']);
            $source->validate(
                $payload['type'],
                ($event->metadata()['staff_recorded'] ?? false) === true,
                isset($event->metadata()['registration_price'])
            );
            $this->chargeSources[$payload['operation_id']] = $source->value;
        }
        if (isset($event->metadata()['registration_price'])) {
            $price = RegistrationPrice::fromRecorded($event->metadata()['registration_price']);
            if (
                $payload['type'] !== 'charge' || ($event->metadata()['staff_recorded'] ?? false)
                || ($payload['minor'] !== $price->amount->minor && !isset($event->metadata()['invoice_charge']))
                || $payload['currency'] !== $price->amount->currency
            ) {
                throw new DomainException('The retained registration charge does not match its price.');
            }
            foreach ($this->registrationCharges[$price->enrollment->value] ?? [] as $existing) {
                if ($this->registrationPrices[$existing]->rule->value === $price->rule->value) {
                    throw new DomainException('This registration already has a charge for this rate.');
                }
            }
            $this->registrationPrices[$payload['operation_id']] = $price;
            $this->registrationCharges[$price->enrollment->value][] = $payload['operation_id'];
        }
        $allocation = isset($event->metadata()["refund_allocations"])
        ? new RefundAllocation($event->metadata()["refund_allocations"])
        : null;
        if ($allocation !== null) {
            $this->postingBalance(
                EntryType::from($payload["type"]),
                new Money($payload["minor"], $payload["currency"]),
                $allocation,
            );
        }
        $this->receiptRoots[$payload["operation_id"]] = $payload["operation_id"];
        if (isset($event->metadata()["payment_details"])) {
            $details = PaymentDetails::fromRecorded($event->metadata()["payment_details"]);
            $this->paymentDetails[$payload["operation_id"]] = $details;
            $this->openingPaymentDetails[$payload["operation_id"]] = $details;
        }
        $this->operations[$payload["operation_id"]] = [
            "type" => $payload["type"],
            "minor" => $payload["minor"],
            "currency" => $payload["currency"],
        ];
        if ($payload["type"] === EntryType::Payment->value) {
            $this->activePaymentByReceipt[$payload["operation_id"]] = $payload["operation_id"];
        }
        if ($allocation !== null) {
            $this->refundAllocations[$payload["operation_id"]] = $allocation;
            $this->changeRefundTotals($payload["operation_id"], 1);
        }
        if (($event->metadata()["staff_recorded"] ?? false) === true) {
            $this->staffRecorded[$payload["operation_id"]] = true;
        }
        $delta = EntryType::from($payload["type"])->balanceSign() * $payload["minor"];
        $this->balance = $this->balance->add(new Money($delta, $payload["currency"]));
        if (isset($event->metadata()["review_hash"])) {
            $this->postingReceipts[$payload["operation_id"]] = [
                "actor" => $payload["actor_id"],
                "hash" => $event->metadata()["review_hash"],
                "result" => [
                    "status" => "posted",
                    "operation_id" => $payload["operation_id"],
                    "balance_minor" => $this->balance->minor,
                    "position" => $event->playhead(),
                ],
            ];
        }
    }
}
