<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Shared\ValueObject\EntityId;
use Domain\Tuition\Service\TuitionLedger;

final class PaymentPlanRecoverySetup
{
    public static function prepare(?\SisFixture $fixture = null): array
    {
        require_once __DIR__ . "/PaymentGatewayFixture.php";
        $g = new PaymentGatewayFixture(fixture: $fixture);
        $s = $g->sis;
        $student = $s->student();
        $r = $s
            ->tuition()
            ->reviewSchedule(
                null,
                0,
                "Fictional tuition",
                "USD",
                $g->income,
                [
                    [
                        "from_milli" => 0,
                        "through_milli" => 999999,
                        "flat_minor" => 0,
                        "rate_minor" => 10000,
                        "rate_from_milli" => 0,
                    ],
                ],
                "Fictional tuition setup.",
            );
        $schedule = new EntityId(
            $s->tuition()->confirm($r["review_token"])["id"],
        );
        $r = $s
            ->tuition()
            ->reviewAssignment(
                "term",
                $s->term,
                $schedule,
                0,
                "Fictional tuition assignment.",
            );
        $s->tuition()->confirm($r["review_token"]);
        $section = $s->section(fee: 1000);
        $s->service->register($student->id, $section->id, true);
        $bill = TuitionLedger::billId($student->id, $s->term);
        $detail = $s->tuition()->bill($bill);
        $r = $s
            ->tuition()
            ->reviewInvoice(
                $bill,
                $detail["version"],
                array_map(
                    static fn(array $l): array => [
                        "key" => $l["key"],
                        "minor" => $l["minor"],
                    ],
                    $detail["lines"],
                ),
                "2026-08-31",
                "Fictional issued tuition.",
            );
        $s->tuition()->confirm($r["review_token"]);
        $definition = [
            "name" => "Fictional two installments",
            "currency" => "USD",
            "sources" => ["term_tuition"],
            "periods" => [
                ["due_day" => 30, "basis_points" => 5000],
                ["due_day" => 60, "basis_points" => 5000],
            ],
        ];
        $r = $s
            ->paymentPlans()
            ->reviewTemplate(
                null,
                0,
                $definition,
                "Fictional installment policy.",
            );
        $template = new EntityId(
            $s->paymentPlans()->confirm($r["review_token"])["id"],
        );
        $r = $s
            ->paymentPlans()
            ->reviewAssignment(
                $schedule,
                $template,
                0,
                "Fictional default arrangement.",
            );
        $s->paymentPlans()->confirm($r["review_token"]);
        return [
            "g" => $g,
            "s" => $s,
            "student" => $student,
            "bill" => $bill,
            "schedule" => $schedule,
            "template" => $template,
            "definition" => $definition,
        ];
    }
}
