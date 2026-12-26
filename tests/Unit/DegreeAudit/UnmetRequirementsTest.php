<?php

declare(strict_types=1);

namespace Tests\Unit\DegreeAudit;

use Domain\DegreeAudit\ValueObject\UnmetRequirements;
use PHPUnit\Framework\TestCase;

final class UnmetRequirementsTest extends TestCase
{
    public function testAGroupAverageBelowItsMinimumIsListedWithItsNumbersInsteadOfAnUnconfirmedPlacement(): void
    {
        $components = [[
            'label' => 'Degree',
            'minimums' => [],
            'groups' => [[
                'name' => 'Fictional major courses',
                'gaps' => ['credit_shortfall_milli' => 0, 'course_shortfall' => 0],
                'average_gpa' => [
                    'status' => 'below_minimum',
                    'required_milli' => 2500,
                    'gpa_milli' => 2000,
                    'best_possible_milli' => 2250,
                ],
            ]],
        ]];
        self::assertSame([[
            'component' => 0,
            'label' => 'Degree',
            'kind' => 'group_gpa',
            'group' => 'Fictional major courses',
            'required_milli' => 2500,
            'observed_milli' => 2000,
            'best_possible_milli' => 2250,
        ]], UnmetRequirements::fromSummary('infeasible', $components));
    }

    public function testAnUndecidedGroupAverageLeavesTheUnconfirmedPlacementNotice(): void
    {
        $components = [[
            'label' => 'Degree',
            'groups' => [[
                'name' => 'Fictional major courses',
                'gaps' => null,
                'average_gpa' => ['status' => 'unknown', 'required_milli' => 2500],
            ]],
        ]];
        self::assertSame(
            [['kind' => 'placement_unconfirmed', 'outcome' => 'needs_review']],
            UnmetRequirements::fromSummary('needs_review', $components),
        );
    }
}
