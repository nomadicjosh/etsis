<?php

declare(strict_types=1);

namespace Tests\Support;

use SisFixture;

/** Canonical fictional owner/staff and published references; links and financial activity use HTTP. */
final class StudentPayerJourneySetup
{
    public static function references(SisFixture $sis): array
    {
        require_once __DIR__ . '/StudentWithdrawalFinanceJourneySetup.php';
        return ['payer_links' => true] + StudentWithdrawalFinanceJourneySetup::references($sis);
    }
}
