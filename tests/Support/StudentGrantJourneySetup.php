<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\Enum\GrantKind;
use Domain\Finance\LedgerLine;
use Domain\Finance\Service\LedgerService;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use SisFixture;

/** Fictional funded references; all student invoices and institutional award decisions use HTTP. */
final class StudentGrantJourneySetup
{
    public static function references(SisFixture $sis): array
    {
        require_once __DIR__ . '/StudentInvoiceRefundJourneySetup.php';
        $references = StudentInvoiceRefundJourneySetup::references($sis);
        $ledger = new LedgerService(
            $sis->journalRepository(),
            $sis->access,
            $sis->transactions,
            $sis->audit,
            $sis->financialCommands(),
            $sis->ledgerControl(),
        );
        $cash = $ledger->addAccount('AID.CASH', 'Fictional institutional funding', 'USD', 'asset');
        $first = $ledger->addAccount('AID.FIRST', 'Fictional first grant source', 'USD', 'liability');
        $second = $ledger->addAccount('AID.SECOND', 'Fictional second grant source', 'USD', 'liability');
        $ledger->post(
            EntityId::generate(),
            'FICTIONAL.AID.OPEN',
            $sis->clock->now(),
            [new LedgerLine($cash, new Money(100000, 'USD')),
                new LedgerLine($first, new Money(-60000, 'USD')),
                new LedgerLine($second, new Money(-40000, 'USD'))],
            'Fictional approved institutional funding setup.',
        );
        return ['institutional_grants' => true, 'grant_liability' => $first->value,
            'second_grant_liability' => $second->value] + $references;
    }

    public static function create(SisFixture $sis): array
    {
        $result = StudentInvoiceRefundJourneySetup::create($sis);
        $roles = new SqlAccessRepository($sis->sql);
        foreach (['sis:aid:read', 'sis:aid:manage', 'sis:aid:award', 'sis:aid:disburse'] as $name) {
            $permission = $sis->sql->rows('sis_access_permissions', ['name' => $name], 1)[0];
            $roles->assign(GrantKind::UserPermission, $sis->access->actor, new EntityId($permission['id']), true);
        }
        return $result;
    }
}
