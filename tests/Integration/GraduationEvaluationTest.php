<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Tests\Support\GraduationFixture;
use Domain\Graduation\ValueObject\GraduationSchema;
use Domain\Graduation\Service\GraduationService;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;

final class GraduationEvaluationTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/GraduationFixture.php';
    }

    public function testOriginalEvaluationRemainsAvailableAfterConferralAndNeverRecalculatesOrChangesFacts(): void
    {
        $f = new GraduationFixture();
        $review = $f->review();
        $f->confirm($review);
        $f->confirm($f->review('confer'));
        $f->confirm($f->review('correct', [
            'title' => 'Corrected fictional credential', 'honors' => 'With distinction',
        ]));
        $f->confirm($f->review('revoke'));
        $before = $f->facts();
        $result = $f->service->evaluation($f->curriculum->student, $f->curriculum->assignment, 1, 'staff');
        self::assertSame(
            GraduationSchema::hash($review['summary']['progress']),
            GraduationSchema::hash($result['summary']),
        );
        self::assertTrue($result['eligible']);
        self::assertSame(GraduationSchema::hash($f->proposal), GraduationSchema::hash($result['proposal']));
        self::assertSame(1, $result['version']);
        self::assertTrue($result['institutional_review']['attested']);
        $after = $f->facts();
        self::assertCount(count($before['sis_audit']) + 1, $after['sis_audit']);
        unset($before['sis_audit'], $after['sis_audit']);
        self::assertSame($before, $after);
    }

    public function testEachDecisionRetainsItsOwnOutcomeAndClearanceConfirmations(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review('eligibility', ['proposal' => $f->proposal,
            'attested' => false, 'history_acknowledged' => false]));
        $f->confirm($f->review());
        $first = $this->read($f, 1);
        $second = $this->read($f, 2);
        self::assertFalse($first['eligible']);
        self::assertSame(['attested' => false, 'history_acknowledged' => false], $first['institutional_review']);
        self::assertTrue($second['eligible']);
        self::assertSame(GraduationSchema::hash($first['summary']), GraduationSchema::hash($second['summary']));
        self::assertSame([1, 2], array_column($f->service->timeline(
            $f->curriculum->student,
            $f->curriculum->assignment,
            'staff'
        )['items'], 'evaluation_version'));
        $this->expectException(HistoryReadLimitException::class);
        $f->sis->graduationReader()->load(
            $f->curriculum->student,
            $f->curriculum->assignment,
            new HistoryReadBudget(maximumEvents: 1),
            1
        );
    }

    public function testLaterAcademicCorrectionsDoNotRewriteAnOriginalEvaluation(): void
    {
        $f = new GraduationFixture();
        $review = $f->review();
        $f->confirm($review);
        $row = $f->sis->sql->rows('sis_academic_credits')[0];
        $section = new EntityId($f->sis->sql->one('sis_enrollments', ['id' => $row['source_id']])['section_id']);
        $date = $f->sis->academicDates()->review(
            $f->curriculum->student,
            $section,
            new EntityId($row['source_id']),
            null,
            2,
            'Fictional correction to an unknown completion date.'
        );
        $f->sis->academicDates()->commit($f->curriculum->student, $section, $date['review_token']);
        try {
            $f->review();
            self::fail('A fresh graduation review now lacks required completion evidence.');
        } catch (ValidationException) {
            self::assertTrue(true);
        }
        $result = $this->read($f);
        self::assertSame(
            GraduationSchema::hash($review['summary']['progress']),
            GraduationSchema::hash($result['summary']),
        );
        self::assertTrue($result['eligible']);
    }

    public function testActualOwnerGetsOnlyCuratedOriginalSummaryAndStaffCannotUseOwnershipBypass(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $f->sis->access->actor = $f->sis->admissions->person(
            $f->sis->admissions->student($f->curriculum->student)->personId
        )->ownerUserId;
        $owner = $this->read($f, channel: 'owner');
        self::assertSame($f->curriculum->student->value, $owner['student_id']);
        self::assertSame($f->curriculum->assignment->value, $owner['pursuit_id']);
        self::assertSame('owner', $owner['channel']);
        self::assertArrayNotHasKey('institutional_review', $owner);
        $encoded = json_encode($owner, JSON_THROW_ON_ERROR);
        $private = ['source_references', 'context_hash', 'inputs', 'reason', 'actor', 'operation_id', 'review_token'];
        foreach ($private as $key) {
            self::assertStringNotContainsString('"' . $key . '"', $encoded);
        }
        self::assertStringNotContainsString('Fictional reviewed graduation evidence.', $encoded);
        $f->sis->access->actor = $f->sis->user();
        $this->expectException(AccessDeniedException::class);
        $this->read($f, channel: 'owner');
    }

    public function testReadRequiresStudentAccessAndOneIndependentGraduationDuty(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $f->sis->access->staff = false;
        foreach ([GraduationService::REVIEW, GraduationService::CONFER] as $duty) {
            $f->sis->access->grants = ['sis:student:read', $duty];
            self::assertTrue($this->read($f)['eligible']);
        }
        foreach ([['sis:student:read'], [GraduationService::REVIEW], []] as $grants) {
            $f->sis->access->grants = $grants;
            $before = $f->facts();
            try {
                $this->read($f);
                self::fail('A required duty was missing.');
            } catch (AccessDeniedException) {
                self::assertSame($before, $f->facts());
            }
        }
        $f->sis->access->grants = ['sis:student:read'];
        self::assertNull($f->service->timeline(
            $f->curriculum->student,
            $f->curriculum->assignment,
            'staff'
        )['items'][0]['evaluation_version']);
    }

    public function testInvalidMissingAndNonEligibilityVersionsAndUnknownChannelsFailClosed(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $f->confirm($f->review('confer'));
        foreach ([0, 2001, 2, 3] as $version) {
            $before = $f->facts();
            try {
                $this->read($f, $version);
                self::fail('Only an existing eligibility event can be selected.');
            } catch (ValidationException | RecordNotFoundException $exception) {
                self::assertInstanceOf($version < 1 || $version > 2000
                    ? ValidationException::class : RecordNotFoundException::class, $exception);
                self::assertSame($before, $f->facts());
            }
        }
        $this->expectException(AccessDeniedException::class);
        $this->read($f, channel: 'eligibility');
    }

    public function testRequiredAuditFailureAndRoutingTamperingRollBackReads(): void
    {
        foreach (['failure', 'routing', 'permission', 'append'] as $mode) {
            $f = new GraduationFixture();
            $f->confirm($f->review());
            $audit = new class ($f, $mode) implements AuditTrail {
                public function __construct(private GraduationFixture $fixture, private string $mode)
                {
                }
                public function record(EntityId $actor, string $action, EntityId $subject): void
                {
                    $this->fixture->sis->audit->record($actor, $action, $subject);
                    match ($this->mode) {
                        'failure' => throw new \RuntimeException('Fictional unavailable audit.'),
                        'routing' => $this->fixture->sis->sql->update(
                            'sis_graduation_cases',
                            ['source_hash' => str_repeat('0', 64)], ['id' => $subject->value]
                        ),
                        'permission' => $this->fixture->sis->access->staff = false,
                        'append' => $this->fixture->confirm($this->fixture->review()),
                    };
                }
                public function forSubject(EntityId $subject): array
                {
                    return [];
                }
            };
            $before = $f->facts();
            try {
                $f->service($audit)->evaluation($f->curriculum->student, $f->curriculum->assignment, 1, 'staff');
                self::fail('Failed final verification must return no private result.');
            } catch (\RuntimeException $exception) {
                self::assertSame(match ($mode) {
                    'failure' => \RuntimeException::class,
                    'routing' => CorruptHistoryException::class,
                    'permission' => AccessDeniedException::class,
                    'append' => \Domain\Shared\Exception\ConcurrentModificationException::class,
                }, $exception::class);
                self::assertSame($before, $f->facts());
            }
        }
    }

    public function testOwnershipMovementDuringRequiredAuditRollsBackAndWrongPursuitIsDenied(): void
    {
        $f = new GraduationFixture();
        $other = $f->anotherCandidate();
        $f->confirm($f->review());
        try {
            $f->service->evaluation($other->curriculum->student, $f->curriculum->assignment, 1, 'staff');
            self::fail('A historical version cannot be selected under another student.');
        } catch (RecordNotFoundException) {
            self::assertTrue(true);
        }
        $person = $f->sis->admissions->person($f->sis->admissions->student($f->curriculum->student)->personId);
        $replacement = $f->sis->user();
        $f->sis->access->actor = $person->ownerUserId;
        $audit = new class ($f, $person->id, $replacement) implements AuditTrail {
            public function __construct(
                private GraduationFixture $fixture,
                private EntityId $person,
                private EntityId $replacement,
            ) {
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                $this->fixture->sis->audit->record($actor, $action, $subject);
                $this->fixture->sis->sql->update(
                    'sis_persons',
                    ['owner_user_id' => $this->replacement->value],
                    ['id' => $this->person->value]
                );
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        $before = $f->facts();
        try {
            $f->service($audit)->evaluation($f->curriculum->student, $f->curriculum->assignment, 1, 'owner');
            self::fail('A moved owner cannot receive private original evidence.');
        } catch (AccessDeniedException) {
            self::assertSame($before, $f->facts());
            self::assertSame($person->ownerUserId->value, $f->sis->admissions->person($person->id)->ownerUserId->value);
        }
    }

    private function read(GraduationFixture $fixture, int $version = 1, string $channel = 'staff'): array
    {
        return $fixture->service->evaluation(
            $fixture->curriculum->student,
            $fixture->curriculum->assignment,
            $version,
            $channel
        );
    }
}
