<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\ValueObject\EntityId;
use Domain\Tuition\Service\TuitionLedger;
use PHPUnit\Framework\TestCase;
use Tests\Support\PaymentGatewayFixture;
use Tests\Support\WorkflowRecoveryFixture;

final class TuitionCapRecoveryTest extends TestCase
{
    private ?WorkflowRecoveryFixture $native = null;

    protected function tearDown(): void
    {
        $this->native?->close();
    }

    public function testPublishedCapAndOriginalInvoiceComparisonSurviveALaterRegistration(): void
    {
        require_once dirname(__DIR__) . '/Support/PaymentGatewayFixture.php';
        if (getenv('ETSIS_WORKFLOW_NATIVE_QUALIFICATION') === '1') {
            require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
            $this->native = new WorkflowRecoveryFixture();
        }
        $fixture = new PaymentGatewayFixture(fixture: $this->native?->sis);
        $sis = $fixture->sis;
        $tuition = $sis->tuition();
        $student = $sis->student()->id;
        $proposal = $tuition->reviewSchedule(null, 0, 'Fictional capped tuition', 'USD', $fixture->income, [[
            'from_milli' => 0, 'through_milli' => 999999, 'flat_minor' => 0,
            'rate_minor' => 10000, 'rate_from_milli' => 0, 'cap_minor' => 25000,
        ]], 'Approve the fictional cap.');
        $publication = $tuition->confirm($proposal['review_token']);
        $assignment = $tuition->reviewAssignment(
            'term',
            $sis->term,
            new EntityId($publication['id']),
            0,
            'Apply the fictional publication to this term.'
        );
        $tuition->confirm($assignment['review_token']);

        $sis->service->register($student, $sis->section(fee: 0)->id);
        $bill = TuitionLedger::billId($student, $sis->term);
        $current = $tuition->bill($bill);
        self::assertSame(25000, $current['pending_minor']);
        $review = $tuition->reviewInvoice(
            $bill,
            $current['version'],
            [['key' => 'tuition', 'minor' => 24000]],
            '2026-08-31',
            'Approve the fictional tuition invoice.'
        );
        $confirmation = $tuition->confirm($review['review_token']);
        $reference = new EntityId($review['operation_id']);
        $invoice = new EntityId($confirmation['id']);
        $original = $tuition->invoice($invoice);
        self::assertSame([
            'uncapped_minor' => 30000, 'cap_minor' => 25000, 'quote_minor' => 25000, 'covered_minor' => 0,
        ], $original['lines'][0]['tuition_cap']);

        $sis->service->register($student, $sis->section(fee: 0)->id);
        $financial = $sis->sql->rows('sis_student_accounts');
        $comparison = $tuition->billReceipt($bill, $reference, compare: true)['comparison'];
        self::assertSame(3000, $comparison['recorded']['credits_milli']);
        self::assertSame(6000, $comparison['current']['credits_milli']);
        self::assertSame(25000, $comparison['current']['quote_minor']);
        self::assertSame(24000, $comparison['current']['invoiced_minor']);
        self::assertSame($original, $tuition->invoice($invoice));
        self::assertSame($financial, $sis->sql->rows('sis_student_accounts'));
    }
}
