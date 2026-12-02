<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\Aid\ValueObject\FederalExchangeRules;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;

final class CodOriginationRulesTest extends TestCase
{
    private function facts(array $changes = []): array
    {
        return array_replace(['purpose' => 'origination', 'source_id' => EntityId::generate()->value,
            'enrollment_date' => '2026-08-15',
            'student_eligibility_code' => '06', 'atb_administrator' => null, 'atb_test' => null,
            'atb_state' => null, 'atb_completed_on' => null, 'verification_status' => '',
            'reference' => 'FICTIONAL.PRIVATE.SOURCE', 'identity_qualified' => true, 'address_qualified' => true,
            'origination_basis_qualified' => true, 'new_award_qualified' => true, 'qualified' => true], $changes);
    }

    private function refuses(array $changes): void
    {
        try {
            FederalExchangeRules::facts($this->facts($changes), 2026, '2026-12-21');
        } catch (\InvalidArgumentException) {
            self::assertTrue(true);
            return;
        }
        self::fail('Invalid COD origination facts were accepted.');
    }

    public function testRetiredCodesUnexpectedAtbTagsAndInvalidEnrollmentOrVerificationValuesAreRejected(): void
    {
        foreach (['05', '08', '11', '13', '99', '6'] as $code) {
            $this->refuses(['student_eligibility_code' => $code]);
        }
        foreach (['02', '04', '06', '07', '09', '10', '14', '15'] as $code) {
            FederalExchangeRules::facts($this->facts(['student_eligibility_code' => $code]), 2026, '2026-12-21');
            $this->refuses(['student_eligibility_code' => $code, 'atb_completed_on' => '2026-08-01']);
        }
        foreach (['2025-09-30', '2027-07-01', '2026-02-30'] as $date) {
            $this->refuses(['enrollment_date' => $date]);
        }
        foreach (['2025-10-01', '2027-06-30'] as $date) {
            FederalExchangeRules::facts($this->facts(['enrollment_date' => $date]), 2026, '2026-12-21');
        }
        $this->refuses(['verification_status' => 'X']);
    }

    public function testAtbTestAndStateCompletionDatesUsePublishedApprovalWindowsAndActualDates(): void
    {
        $test = ['student_eligibility_code' => '12', 'atb_administrator' => '01', 'atb_test' => '13',
            'atb_completed_on' => '2020-06-26'];
        FederalExchangeRules::facts($this->facts($test), 2026, '2026-12-21');
        $this->refuses(array_replace($test, ['atb_completed_on' => '2020-06-25']));
        $this->refuses(array_replace($test, ['atb_administrator' => '03']));
        $this->refuses(array_replace($test, ['atb_test' => '99']));
        $this->refuses(array_replace($test, ['atb_completed_on' => '2026-12-22']));
        $state = ['student_eligibility_code' => '03', 'atb_state' => 'CA', 'atb_completed_on' => '2024-07-31'];
        FederalExchangeRules::facts($this->facts($state), 2026, '2026-12-21');
        $this->refuses(array_replace($state, ['atb_completed_on' => '2024-07-30']));
        $this->refuses(array_replace($state, ['atb_state' => 'NY']));
        $state['atb_state'] = 'IL';
        $state['atb_completed_on'] = '2026-05-15';
        FederalExchangeRules::facts($this->facts($state), 2026, '2026-12-21');
        $this->refuses(array_replace($state, ['atb_completed_on' => '2026-05-16']));
        $this->refuses(['student_eligibility_code' => '03']);
        $this->refuses(['student_eligibility_code' => '01']);
    }
}
