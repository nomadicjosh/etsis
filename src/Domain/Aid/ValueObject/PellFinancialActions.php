<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Brick\Math\BigInteger;
use DateTimeImmutable;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Actual account-credit decisions remain separate from authorization and external cash/COD settlement. */
final class PellFinancialActions
{
    public const array QUALIFICATIONS = [
        'eligibility_qualified', 'notice_qualified', 'funding_qualified',
        'allowability_qualified', 'cash_qualified', 'qualified',
    ];

    public static function paid(#[\SensitiveParameter] array $definition, ?string $source = null): int
    {
        $total = 0;
        foreach ($definition['financial_actions'] as $action) {
            if ($source === null || $action['source_id'] === $source) {
                $total += $action['amount_minor'];
            }
        }
        return $total;
    }

    public static function validate(#[\SensitiveParameter] array $definition): void
    {
        $actions = $definition['financial_actions'];
        if (!is_array($actions) || !array_is_list($actions) || count($actions) > 63) {
            throw new InvalidArgumentException();
        }
        $seen = [];
        $paid = [];
        foreach ($actions as $action) {
            if (!is_array($action)) {
                throw new InvalidArgumentException();
            }
            self::action($action);
            if (isset($seen[$action['id']]) || $definition['cancelled']) {
                throw new InvalidArgumentException();
            }
            $seen[$action['id']] = true;
            $source = $action['source_id'];
            $paid[$source] = ($paid[$source] ?? 0) + $action['amount_minor'];
            $period = array_find($definition['periods'], static fn(array $p): bool => $p['source']['id'] === $source);
            if ($period === null || $paid[$source] > $period['amount_minor']) {
                throw new InvalidArgumentException(trans(
                    'Actual Pell credits cannot exceed their approved period amount.'
                ));
            }
        }
    }

    public static function action(#[\SensitiveParameter] array $action): void
    {
        LedgerSchema::keys($action, [
            'id', 'source_id', 'authorization', 'account_id', 'account_position', 'amount_minor', 'counterpart',
            'posted_on', 'cod_reporting_due_on', 'notice', 'funding_reference',
            'requirements_reference', 'qualifications',
            'accounting', 'cash_input', 'cash_before', 'cash_after', 'cash_rules',
        ]);
        foreach (['id', 'source_id', 'account_id'] as $key) {
            new EntityId($action[$key]);
        }
        if (
            !is_int($action['account_position']) || $action['account_position'] < 1 ||
            !is_int($action['amount_minor']) || $action['amount_minor'] < 1 ||
            $action['amount_minor'] > 99999999
        ) {
            throw new InvalidArgumentException();
        }
        PellCreditAuthorization::validate($action['authorization']);
        $period = $action['authorization']['period'];
        if ($period['source']['id'] !== $action['source_id'] || $action['amount_minor'] > $period['amount_minor']) {
            throw new InvalidArgumentException();
        }
        LedgerSchema::account($action['counterpart']);
        EligibilityRules::date($action['posted_on']);
        if (
            $action['cod_reporting_due_on'] !== PellCashRules::codReportingDueOn(
                $action['posted_on'],
                $action['cash_rules']
            )
        ) {
            throw new InvalidArgumentException();
        }
        if (
            $action['posted_on'] < PellCashRules::earliestCreditTermDate(
                $period['source']['starts_on'],
                $action['cash_rules']
            ) || $action['posted_on'] > $period['source']['ends_on']
        ) {
            throw new InvalidArgumentException(trans(
                'Qualify the applicable Pell disbursement timing before posting.'
            ));
        }
        foreach (['funding_reference', 'requirements_reference'] as $key) {
            SapRules::text($action[$key], 200);
        }
        LedgerSchema::keys($action['qualifications'], self::QUALIFICATIONS);
        foreach (self::QUALIFICATIONS as $key) {
            if ($action['qualifications'][$key] !== true) {
                throw new InvalidArgumentException(trans(
                    'Complete the independent actual Pell disbursement qualifications.'
                ));
            }
        }
        LedgerSchema::keys($action['notice'], ['sent_at', 'sent_on', 'reference', 'award_minor', 'qualified']);
        SapRules::text($action['notice']['reference'], 200);
        EligibilityRules::date($action['notice']['sent_on']);
        $sent = $action['notice']['sent_at'] === null ? null
        : DateTimeImmutable::createFromFormat(DATE_ATOM, $action['notice']['sent_at']);
        if (
            $sent === false || ($sent !== null && ($sent->format(DATE_ATOM) !== $action['notice']['sent_at'] ||
                $sent->setTimezone(new \DateTimeZone($action['accounting']['timezone']))->format('Y-m-d') !==
                    $action['notice']['sent_on'])) || $action['notice']['sent_on'] > $action['posted_on'] ||
            $action['notice']['award_minor'] !== $action['authorization']['award_minor'] ||
            $action['notice']['qualified'] !== true
        ) {
            throw new InvalidArgumentException(trans(
                'Retain the actual prior notice for this complete approved Pell award.'
            ));
        }
        LedgerSchema::keys($action['accounting'], [
            'book_id', 'book_position', 'book_event_id', 'period_id', 'period_position', 'timezone',
        ]);
        foreach (['book_id', 'book_event_id', 'period_id'] as $key) {
            new EntityId($action['accounting'][$key]);
        }
        foreach (['book_position', 'period_position'] as $key) {
            if (!is_int($action['accounting'][$key]) || $action['accounting'][$key] < 1) {
                throw new InvalidArgumentException();
            }
        }
        new \DateTimeZone($action['accounting']['timezone']);
        if (
            $action['cash_input']['period_id'] !== $period['source']['period_id'] ||
            $action['cash_input']['first_day'] !== $period['source']['starts_on'] ||
            $action['cash_input']['reviewed_on'] !== $action['posted_on'] ||
            LedgerSchema::hash(PellCashRules::position($action['cash_input'], $action['cash_rules'])) !==
            LedgerSchema::hash($action['cash_before']) ||
            LedgerSchema::hash(self::afterCash($action)) !== LedgerSchema::hash($action['cash_after'])
        ) {
            throw new InvalidArgumentException(trans(
                'Retain the exact qualified cash position and original deadline lots.'
            ));
        }
    }

    public static function afterCash(#[\SensitiveParameter] array $action): array
    {
        $before = PellCashRules::position($action['cash_input'], $action['cash_rules']);
        if ($before['status'] === 'reconciliation_required') {
            throw new InvalidArgumentException(trans('Resolve the actual cash position before another Pell credit.'));
        }
        $credit = BigInteger::max(BigInteger::zero(), BigInteger::of($before['title_iv_net_minor'])
            ->plus($action['amount_minor'])->minus($before['allowable_charges_minor']));
        $outstanding = BigInteger::max(BigInteger::zero(), $credit->minus($before['cash_paid_minor']));
        $new = $outstanding->minus($before['outstanding_minor'])->toInt();
        $input = $action['cash_input'];
        $input['credits'][] = ['id' => PellReceipt::forAction(new EntityId($action['id']))->value,
            'minor' => $action['amount_minor'], 'reversed_minor' => 0, 'title_iv' => true];
        if ($new > 0) {
            $input['lots'][] = ['id' => DerivedIdentity::from(new EntityId($action['id']), 'sis.pell.cash_lot')->value,
                'created_on' => $action['posted_on'], 'outstanding_minor' => $new];
        }
        return PellCashRules::position($input, $action['cash_rules']);
    }
}
