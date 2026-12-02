<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\Aid\ValueObject\PellAwardRules;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;

final class PellAwardRulesTest extends TestCase
{
    private function period(
        int $n,
        int $scheduled = 739500,
        ?int $remaining = null,
    ): array {
        return [
            "amount_minor" => intdiv($scheduled, 2),
            "source" => [
                "id" => EntityId::generate()->value,
                "event_id" => EntityId::generate()->value,
                "version" => 1,
                "source_hash" => str_repeat("a", 64),
                "period_id" => EntityId::generate()->value,
                "pursuit_id" => EntityId::generate()->value,
                "starts_on" => $n === 1 ? "2026-08-01" : "2027-01-05",
                "ends_on" => $n === 1 ? "2026-12-20" : "2027-05-20",
                "reviewed_on" => "2026-12-01",
                "scheduled_numerator" => (string) $scheduled,
                "scheduled_denominator" => "1",
                "limit" => [
                    "additional_minor" => intdiv($scheduled, 2),
                    "quantum_minor" => 1,
                    "annual_remaining_numerator" =>
                        (string) ($remaining ?? $scheduled),
                    "annual_remaining_denominator" => "1",
                    "lifetime_remaining_numerator" =>
                        (string) ($remaining ?? $scheduled),
                    "lifetime_remaining_denominator" => "1",
                    "sequence_remaining_numerator" => (string) $scheduled,
                    "sequence_remaining_denominator" => "1",
                ],
            ],
        ];
    }

    public function testDifferentScheduledBasesConsumeTheirOwnExactPercentagesAcrossTheAnnualReservation(): void
    {
        self::assertSame(
            689500,
            PellAwardRules::total([$this->period(1), $this->period(2, 639500)]),
        );
        $one = $this->period(1);
        $two = $this->period(2);
        $two["source"]["limit"]["lifetime_remaining_numerator"] = "739499";
        $this->expectException(\InvalidArgumentException::class);
        PellAwardRules::total([$one, $two]);
    }

    public function testIndividuallyPermittedAmountsCannotDoubleReserveACommonRemainingHalfAward(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        PellAwardRules::total([
            $this->period(1, remaining: 369750),
            $this->period(2, remaining: 369750),
        ]);
    }

    public function testDuplicateOverlappingPeriodsAndWrongRoundingQuantaAreRejected(): void
    {
        $first = $this->period(1);
        $duplicate = $this->period(2);
        $duplicate["source"]["period_id"] = $first["source"]["period_id"];
        $overlap = $this->period(2);
        $overlap["source"]["starts_on"] = "2026-12-20";
        $quantum = $first;
        $quantum["source"]["limit"]["quantum_minor"] = 100;
        foreach (
            [[$first, $duplicate], [$first, $overlap], [$quantum]] as $periods
        ) {
            try {
                PellAwardRules::total($periods);
                self::fail("An unsupported reservation was accepted.");
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testInstitutionIdentifiersAndPublicationAreRequiredForAnAwardSnapshot(): void
    {
        $settings = ['year' => 2026, 'source_kind' => 'School', 'source_routing_id' => '11111111',
            'reporting_routing_id' => '11111111', 'attended_routing_id' => '22222222',
            'enrollment_school_code' => '00111111', 'participation_reference' => 'FICTIONAL.PRIVATE.APPROVAL',
            'transport' => 'saig'];
        PellAwardRules::institution($settings, published: false);
        foreach ([$settings, $settings + ['publication' => []]] as $invalid) {
            try {
                PellAwardRules::institution($invalid);
                self::fail('An unpublished institution was accepted.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        $settings['publication'] = ['id' => EntityId::generate()->value, 'version' => 1,
            'event_id' => EntityId::generate()->value, 'source_hash' => str_repeat('a', 64)];
        PellAwardRules::institution($settings);
        $settings['attended_routing_id'] = '00000001';
        $this->expectException(\InvalidArgumentException::class);
        PellAwardRules::institution($settings);
    }
}
