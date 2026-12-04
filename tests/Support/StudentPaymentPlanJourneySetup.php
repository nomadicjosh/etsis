<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Finance\Service\LedgerService;
use Domain\Shared\ValueObject\EntityId;
use SisFixture;

/** Fictional reference setup; registration, invoices, requests and decisions belong to the journey. */
final class StudentPaymentPlanJourneySetup
{
    public static function create(SisFixture $sis): array
    {
        $ledger = new LedgerService(
            $sis->journalRepository(),
            $sis->access,
            $sis->transactions,
            $sis->audit,
            $sis->financialCommands(),
            $sis->ledgerControl(),
        );
        $income = $ledger->addAccount('FICTIONAL.REV', 'Fictional tuition revenue', 'USD', 'income');
        $cash = $ledger->addAccount('FICTIONAL.CASH', 'Fictional received cash', 'USD', 'asset');
        $mapping = $sis->studentLedger()->reviewMapping(
            'USD',
            'UTC',
            'FICTIONAL.AR',
            'Fictional student receivables',
            $income,
            $cash,
            $cash,
            [],
            [],
            'Fictional prospective accounting setup.',
        );
        $sis->studentLedger()->confirm($mapping['review_token']);
        $period = $sis->studentLedger()->reviewPeriod(
            'USD',
            'Fictional August',
            '2026-08-01',
            '2026-08-31',
            'Fictional open accounting period.',
        );
        $sis->studentLedger()->confirm($period['review_token']);
        $review = $sis->tuition()->reviewSchedule(
            null,
            0,
            'Fictional plan tuition',
            'USD',
            $income,
            [['from_milli' => 0, 'through_milli' => 999999, 'flat_minor' => 30000,
                'rate_minor' => 0, 'rate_from_milli' => 0]],
            'Fictional term tuition publication.',
        );
        $schedule = new EntityId($sis->tuition()->confirm($review['review_token'])['id']);
        $review = $sis->tuition()->reviewAssignment(
            'term',
            $sis->term,
            $schedule,
            0,
            'Fictional term tuition selection.',
        );
        $sis->tuition()->confirm($review['review_token']);
        $review = $sis->paymentPlans()->reviewTemplate(
            null,
            0,
            ['name' => 'Fictional two installments', 'currency' => 'USD', 'sources' => ['term_tuition'],
                'periods' => [['due_day' => 30, 'basis_points' => 5000],
                    ['due_day' => 60, 'basis_points' => 5000]]],
            'Fictional installment template publication.',
        );
        $template = new EntityId($sis->paymentPlans()->confirm($review['review_token'])['id']);
        $review = $sis->paymentPlans()->reviewAssignment(
            $schedule,
            $template,
            0,
            'Fictional default payment plan selection.',
        );
        $sis->paymentPlans()->confirm($review['review_token']);
        $staff = $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Student Accounts Staff',
            'student.accounts@example.invalid',
            'fictional_accounts',
            \Codefy\Framework\Support\Password::hash('Fictional student accounts password only.'),
        );
        $sis->access->actor = $staff->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, [
            'admin:dashboard', 'sis:student:read', 'sis:finance:read', 'sis:finance:post',
        ]);
        return ['checked_authority' => true];
    }
}
