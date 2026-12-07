<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Shared\ValueObject\EntityId;
use ProgramPublicationFixture;
use SisFixture;

/** Published reference definitions only; the journey records cohort decisions through ordinary HTTP. */
final class StudentCohortJourneySetup
{
    public static function create(SisFixture $sis): array
    {
        require_once __DIR__ . '/ProgramPublicationFixture.php';
        $publications = new ProgramPublicationFixture($sis);
        $result = [];
        foreach (['cohort_a' => 2031, 'cohort_b' => 2032] as $key => $year) {
            $calendar = $publications->calendar->year($year);
            $review = $publications->service->review(
                $sis->program,
                new EntityId($calendar['id']),
                'Fictional published cohort reference.'
            );
            $result[$key] = $publications->service->publish($sis->program, $review['review_token'])['operation_id'];
        }
        return $result;
    }
}
