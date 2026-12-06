<?php

declare(strict_types=1);

namespace Tests\Support;

use DateTimeImmutable;
use Domain\Person\Person;
use Domain\Shared\ValueObject\EntityId;
use SisFixture;

/** Published fictional policies and canonical accounts only; student facts belong to actual HTTP workflows. */
final class StudentLoadStandingJourneySetup
{
    public static function references(SisFixture $sis): array
    {
        $sis->clock->time = new DateTimeImmutable('2027-08-20T10:00:00-07:00');
        $loads = $sis->loadPolicies();
        $review = $loads->review(null, ['bands' => [
            ['code' => 'PART', 'label' => 'Fictional part time', 'min_credits_milli' => 0],
            ['code' => 'FULL', 'label' => 'Fictional full time', 'min_credits_milli' => 3000],
        ]], $loads->view()['revision'], 'Fictional published registration-load bands.');
        $loads->publish(
            null,
            new EntityId($review['operation_id']),
            $review['definition'],
            $review['revision'],
            $review['reason'],
            $review['review_token']
        );
        $standing = $sis->standingService();
        $reviewDefinition = $standing->saveDefinition(
            null,
            'FICT-REVIEW',
            'Fictional academic review',
            true,
            null,
            \Domain\Shared\ValueObject\EntityId::generate(),
        );
        $good = $standing->saveDefinition(
            null,
            'FICT-GOOD',
            'Fictional good standing',
            true,
            null,
            \Domain\Shared\ValueObject\EntityId::generate(),
        );
        $policies = $sis->standingPolicies();
        $policy = $policies->review([
            'enabled' => true, 'minimum_gpa_credits_milli' => 0, 'gpa_basis' => 'cumulative',
            'load_requirement' => [
                'minimum_credits_milli' => 1000, 'maximum_credits_milli' => null, 'classification_code' => null,
            ],
            'bands' => [
                ['minimum_gpa_milli' => 0, 'definition_id' => $reviewDefinition['id'],
                    'code' => $reviewDefinition['code'], 'title' => $reviewDefinition['title']],
                ['minimum_gpa_milli' => 3500, 'definition_id' => $good['id'],
                    'code' => $good['code'], 'title' => $good['title']],
            ],
        ], $policies->view()['version'], 'Fictional published GPA and deliberately selected load policy.');
        $policies->publish(
            new EntityId($policy['publication_id']),
            $policy['rules'],
            $policy['version'],
            $policy['reason'],
            $policy['review_token']
        );
        return [];
    }

    public static function owner(SisFixture $sis): Person
    {
        return $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Browser Student',
            'standing.student@example.invalid',
            'standing_student',
            \Codefy\Framework\Support\Password::hash('Fictional standing student password only.'),
        );
    }

    public static function create(SisFixture $sis): array
    {
        $officer = $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Registrar',
            'standing.registrar@example.invalid',
            'standing_registrar',
            \Codefy\Framework\Support\Password::hash('Fictional standing registrar password only.'),
        );
        $sis->access->actor = $officer->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, [
            'admin:dashboard', 'sis:admissions:manage', 'sis:admissions:offers', 'sis:student:read',
            'sis:degree-audit:assign', 'sis:load:policy', 'sis:load:determine', 'sis:standing:manage',
            'sis:standing:configure', 'sis:audit:read', 'sis:registration:manage',
            'sis:registration:credits:amend', 'sis:gradebook:manage', 'sis:gradebook:amend',
            'sis:gradebook:approve',
        ]);
        return ['checked_authority' => true];
    }
}
