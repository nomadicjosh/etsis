<?php

declare(strict_types=1);

namespace Tests\Unit;

use Application\Http\Security\PortalContinuation;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;

final class PortalContinuationTest extends TestCase
{
    public function testOnlyPublicTypedSelectionsSurviveAnExplicitApplyContinuation(): void
    {
        $program = EntityId::generate()->value;
        $term = EntityId::generate()->value;
        $input = ['continue' => 'apply', 'program' => $program, 'term' => $term,
            'return' => 'https://example.invalid/untrusted', 'person_id' => EntityId::generate()->value];
        self::assertSame(
            '?continue=apply&program=' . $program . '&term=' . $term,
            PortalContinuation::query($input)
        );
        self::assertSame(
            '/portal/apply/?program=' . $program . '&term=' . $term,
            PortalContinuation::target($input)
        );
        self::assertSame('', PortalContinuation::query(['program' => $program]));
        foreach (['https://example.invalid/', '../account', ['injected'], '', '<script>', 42] as $invalid) {
            self::assertSame('?continue=apply', PortalContinuation::query([
                'continue' => 'apply', 'program' => $invalid, 'term' => $invalid,
            ]));
        }
    }

    public function testRegistrationOnlyRetainsTypedPublicSearchFields(): void
    {
        $section = EntityId::generate()->value;
        $term = EntityId::generate()->value;
        $values = ['continue' => 'registration', 'section' => $section, 'term' => $term,
            'student' => EntityId::generate()->value, 'program' => $term, 'return' => '//example.invalid'];
        self::assertSame('?continue=registration&section=' . $section . '&term=' . $term, PortalContinuation::query($values));
        self::assertSame('/portal/student/registration/?section=' . $section . '&term=' . $term, PortalContinuation::target($values));
        foreach (['invalid', '', 4, ['section'], null] as $invalid) {
            self::assertSame([], PortalContinuation::fields(['section' => $invalid] + $values));
        }
        self::assertSame([], PortalContinuation::fields(['continue' => 'registration', 'student' => $term]));
        self::assertSame([], PortalContinuation::fields(['continue' => 'https://example.invalid'] + $values));
    }
}
