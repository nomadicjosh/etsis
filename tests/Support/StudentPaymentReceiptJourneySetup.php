<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\Enum\GrantKind;
use Domain\Finance\Service\LedgerService;
use Domain\Payments\Service\GatewayConfiguration;
use Domain\Payments\Service\GatewaySetup;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use Infrastructure\Persistence\Repository\SqlGatewayRepository;
use SisFixture;

/** Published references and fictional routing only; registrations, captures and receipt decisions use HTTP. */
final class StudentPaymentReceiptJourneySetup
{
    public static function references(SisFixture $sis): array
    {
        require_once __DIR__ . '/StudentWithdrawalFinanceJourneySetup.php';
        require_once __DIR__ . '/FictionalGatewayClient.php';
        require_once __DIR__ . '/FictionalGatewayPolicy.php';
        $references = StudentWithdrawalFinanceJourneySetup::references($sis);
        $sis->registrationService();
        $sis->sql->update('users', ['sign_in_enabled' => 1], ['user_id' => $sis->access->actor->value]);
        $roles = new SqlAccessRepository($sis->sql);
        foreach ([GatewaySetup::MANAGE, 'sis:finance:ledger'] as $name) {
            $permission = $sis->sql->rows('sis_access_permissions', ['name' => $name], 1)[0];
            $roles->assign(GrantKind::UserPermission, $sis->access->actor, new EntityId($permission['id']), true);
        }
        $ledger = new LedgerService(
            $sis->journalRepository(),
            $sis->access,
            $sis->transactions,
            $sis->audit,
            $sis->financialCommands(),
            $sis->ledgerControl(),
        );
        $income = $ledger->addAccount('RECEIPT.REV', 'Fictional tuition income', 'USD', 'income');
        $clearing = $ledger->addAccount('RECEIPT.CLEAR', 'Fictional clearing', 'USD', 'asset');
        $review = $sis->studentLedger()->reviewMapping(
            'USD',
            'UTC',
            'RECEIPT.AR',
            'Fictional receivable',
            $income,
            $clearing,
            $clearing,
            [],
            [],
            'Fictional approved receipt accounting.',
        );
        $sis->studentLedger()->confirm($review['review_token']);
        $review = $sis->studentLedger()->reviewPeriod(
            'USD',
            'Fictional receipt period',
            '2026-08-01',
            '2026-08-31',
            'Fictional open accounting period.',
        );
        $sis->studentLedger()->confirm($review['review_token']);
        $setup = new GatewaySetup(
            new GatewayConfiguration(new SqlGatewayRepository($sis->sql), $sis->dropCipher, $sis->ledgerControl()),
            new FictionalGatewayClient(),
            new FictionalGatewayPolicy(),
            $ledger,
            $sis->access,
            $roles,
            $sis->transactions,
            $sis->audit,
            $sis->clock,
            new ReviewProof($sis->dropCipher, $sis->clock),
        );
        $review = $setup->review('connection', [
            'id' => null, 'version' => 0, 'name' => 'Fictional receipt gateway', 'enabled' => true,
            'live' => false, 'currency' => 'USD', 'asset_id' => $clearing->value,
            'secret' => 'sk_test_fictional', 'webhook' => 'whsec_fictional',
        ], 'Fictional reviewed payment routing.');
        $connection = $setup->confirm(new EntityId($review['review_id']), $review['review_token']);
        $review = $setup->review('route', [
            'purpose' => 'account', 'currency' => 'USD', 'version' => 0, 'connection_id' => $connection['id'],
        ], 'Fictional reviewed term-account route.');
        $setup->confirm(new EntityId($review['review_id']), $review['review_token']);
        return ['payment_receipts' => true] + $references;
    }
}
