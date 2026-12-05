<?php

declare(strict_types=1);

namespace Tests\Support;

use SisFixture;

/** Published references only; every registration, reprice, invoice and payment belongs to the browser. */
final class StudentInvoiceJourneySetup
{
    public static function references(SisFixture $sis): array
    {
        require_once __DIR__ . '/StudentInvoiceRefundJourneySetup.php';
        $references = StudentInvoiceRefundJourneySetup::references($sis);
        $next = new OfferingCreditFixture($sis, fee: 10001);
        $next->bind();
        $next->select($next->publish());
        return [
            'next_section' => $next->section->id->value,
            'next_course_code' => $sis->registration->course($next->section->courseId)->code,
        ] + $references;
    }
}
