<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Finance\Enum\BillingBasis;
use Domain\Finance\Service\TermBillingService;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\ValueObject\EntityId;
use EventStoreFixture;
use Infrastructure\Persistence\Repository\EventSourcedBillingRuleRepository;
use SisFixture;

/** Published references only; every registration, reprice, invoice and payment belongs to the browser. */
final class StudentInvoiceJourneySetup
{
    public static function references(SisFixture $sis, bool $creditFee = false): array
    {
        require_once __DIR__ . '/StudentInvoiceRefundJourneySetup.php';
        $references = StudentInvoiceRefundJourneySetup::references($sis);
        if ($creditFee) {
            $db = $sis->connection->queryBuilder();
            $rules = new TermBillingService(
                new EventSourcedBillingRuleRepository(
                    $sis->sql,
                    EventStoreFixture::framework($db),
                    $sis->transactions,
                    EventStoreFixture::financialWriter($db),
                ),
                $sis->access,
                $sis->transactions,
                $sis->audit,
                $sis->financialCommands(),
            );
            $rules->define(
                EntityId::generate(),
                $sis->term,
                null,
                'Fictional laboratory fee',
                'fee',
                new Money(500, 'USD'),
                'Fictional laboratory fee approved.',
                BillingBasis::RegisteredCredit,
            );
        }
        $next = new OfferingCreditFixture($sis, fee: 10001);
        $next->bind();
        $next->select($next->publish());
        return [
            'next_section' => $next->section->id->value,
            'next_course_code' => $sis->registration->course($next->section->courseId)->code,
        ] + $references;
    }
}
