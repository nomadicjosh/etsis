<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Finance\Service\LedgerService;
use Domain\Access\Enum\GrantKind;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use SisFixture;

/** Approved fictional references only; billing and withdrawal outcomes use actual HTTP commands. */
final class StudentInvoiceRefundJourneySetup
{
    public static function references(SisFixture $sis): array
    {
        require_once __DIR__ . '/StudentWithdrawalFinanceJourneySetup.php';
        $references = StudentWithdrawalFinanceJourneySetup::references($sis);
        $ledger = new LedgerService(
            $sis->journalRepository(),
            $sis->access,
            $sis->transactions,
            $sis->audit,
            $sis->financialCommands(),
            $sis->ledgerControl(),
        );
        $income = $ledger->addAccount('FICTIONAL.REV', 'Fictional tuition income', 'USD', 'income');
        $cash = $ledger->addAccount('FICTIONAL.CASH', 'Fictional received cash', 'USD', 'asset');
        $review = $sis->studentLedger()->reviewMapping(
            'USD',
            'UTC',
            'FICTIONAL.AR',
            'Fictional receivables',
            $income,
            $cash,
            $cash,
            [],
            [],
            'Fictional approved accounting references.',
        );
        $sis->studentLedger()->confirm($review['review_token']);
        $review = $sis->studentLedger()->reviewPeriod(
            'USD',
            'Fictional August',
            '2026-08-01',
            '2026-08-31',
            'Fictional open accounting period.',
        );
        $sis->studentLedger()->confirm($review['review_token']);
        $review = $sis->tuition()->reviewSchedule(
            null,
            0,
            'Fictional invoice tuition',
            'USD',
            $income,
            [['from_milli' => 0, 'through_milli' => 999999, 'flat_minor' => 30000,
                'rate_minor' => 0, 'rate_from_milli' => 0]],
            'Fictional retained tuition publication.',
        );
        $schedule = new EntityId($sis->tuition()->confirm($review['review_token'])['id']);
        $review = $sis->tuition()->reviewAssignment(
            'term',
            $sis->term,
            $schedule,
            0,
            'Fictional tuition selection.',
        );
        $sis->tuition()->confirm($review['review_token']);
        return ['tuition_schedule' => $schedule->value] + $references;
    }

    public static function create(SisFixture $sis): array
    {
        $result = StudentWithdrawalFinanceJourneySetup::create($sis);
        $permission = $sis->sql->rows('sis_access_permissions', ['name' => 'sis:finance:ledger'], 1)[0];
        new SqlAccessRepository($sis->sql)->assign(
            GrantKind::UserPermission,
            $sis->access->actor,
            new EntityId($permission['id']),
            true,
        );
        return $result;
    }
}
