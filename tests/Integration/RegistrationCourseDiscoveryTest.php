<?php

declare(strict_types=1);

namespace Tests\Integration;

use CampusFixture;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;

final class RegistrationCourseDiscoveryTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/CampusFixture.php';
    }

    public function testExactCourseFilterKeepsSimilarCodesAndUnknownCoursesOutOfRegistrationDiscovery(): void
    {
        $c = new CampusFixture();
        $f = $c->sis;
        $wanted = $f->section();
        $similar = $f->section();
        $f->sql->update('sis_courses', ['code' => 'HIST.101'], ['id' => $wanted->courseId->value]);
        $f->sql->update('sis_courses', ['code' => 'HIST.101.EXTRA'], ['id' => $similar->courseId->value]);

        self::assertCount(2, $c->service->catalog($f->term, 'HIST.101')['items']);
        $exact = $c->service->catalog($f->term, 'HIST.101', courseId: $wanted->courseId)['items'];
        self::assertSame([$wanted->id->value], array_column($exact, 'id'));
        self::assertSame([$wanted->courseId->value], array_column($exact, 'course_id'));
        self::assertSame([], $c->service->catalog($f->term, 'EXTRA', courseId: $wanted->courseId)['items']);
        self::assertSame([], $c->service->catalog(
            $f->term,
            courseId: $wanted->courseId,
            sectionId: $similar->id,
        )['items']);
        self::assertSame([], $c->service->catalog($f->term, courseId: EntityId::generate())['items']);
    }
}
