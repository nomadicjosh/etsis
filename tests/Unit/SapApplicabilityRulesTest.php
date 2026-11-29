<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\Aid\ValueObject\SapApplicabilityRules;
use Domain\Aid\ValueObject\SapPolicyRules;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;

final class SapApplicabilityRulesTest extends TestCase
{
    private function schedule(): array
    {
        $base = ['from' => '2026-01-01', 'through' => null, 'policy_name' => 'Fictional SAP',
            'policy' => ['id' => EntityId::generate()->value, 'version' => 1,
                'event_id' => EntityId::generate()->value]];
        $cohort = ['id' => EntityId::generate()->value, 'code' => '2026-2027'];
        return ['kind' => 'schedule', 'name' => 'Fictional category schedule', 'active' => true,
            'program' => ['id' => EntityId::generate()->value, 'code' => 'FICT', 'title' => 'Fictional program'],
            'entries' => [
                $base + ['categories' => ['cohort' => $cohort, 'load_code' => 'FULL']],
                $base + ['categories' => ['cohort' => $cohort, 'load_code' => 'PART']],
                $base + ['categories' => ['cohort' => ['id' => EntityId::generate()->value, 'code' => '2027-2028'],
                    'load_code' => null]],
            ]];
    }

    public function testDateAndCategoryIntersectionsAreExactAndOpenEndedDisjointPeriodsAreAllowed(): void
    {
        $d = $this->schedule();
        SapPolicyRules::schedule($d);
        $year = $d['entries'][0]['categories']['cohort']['id'];
        foreach (['FULL' => 0, 'PART' => 1] as $load => $index) {
            self::assertSame($d['entries'][$index], SapPolicyRules::entry(
                $d,
                '2026-01-01',
                ['cohort_year_id' => $year, 'load_code' => $load]
            ));
        }
        self::assertSame($d['entries'][2], SapPolicyRules::entry(
            $d,
            '2099-12-31',
            ['cohort_year_id' => $d['entries'][2]['categories']['cohort']['id'], 'load_code' => null]
        ));
        self::assertNull(SapPolicyRules::entry($d, '2025-12-31'));
        self::assertNull(SapPolicyRules::entry($d, '2026-01-01', ['cohort_year_id' => $year, 'load_code' => 'HALF']));
    }

    public function testOverlappingAnyAndSpecificCategoriesAreRefusedWithoutPriorityRules(): void
    {
        foreach (['same', 'cohort', 'load', 'both', 'unordered'] as $change) {
            $d = $this->schedule();
            if ($change === 'same') {
                $d['entries'][1] = $d['entries'][0];
            } elseif ($change === 'both') {
                unset($d['entries'][0]['categories']);
            } elseif ($change === 'unordered') {
                $d['entries'][0]['from'] = '2026-02-01';
            } else {
                $d['entries'][1]['categories'][$change === 'cohort' ? 'cohort' : 'load_code'] = null;
                if ($change === 'cohort') {
                    $d['entries'][1]['categories']['load_code'] = 'FULL';
                }
            }
            try {
                SapPolicyRules::schedule($d);
                self::fail('An ambiguous or unordered category schedule was accepted.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testCategoryFieldsRequireExplicitNullableSelectorsAndValidCodes(): void
    {
        foreach (
            [[], ['cohort' => null, 'load_code' => null], ['cohort' => null, 'load_code' => 'full'],
            ['cohort' => null, 'load_code' => str_repeat('A', 33)]] as $categories
        ) {
            try {
                SapApplicabilityRules::categories($categories);
                self::fail('An invalid category definition was accepted.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        SapApplicabilityRules::categories(['cohort' => null, 'load_code' => 'F/T-1.0']);
        $d = $this->schedule();
        $this->expectException(\InvalidArgumentException::class);
        SapPolicyRules::entry($d, '2026-01-01');
    }
}
