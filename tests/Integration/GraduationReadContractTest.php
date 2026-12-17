<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\GraduationFixture;

final class GraduationReadContractTest extends TestCase
{
    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/Support/GraduationFixture.php';
    }

    public function testCandidatePagesBindTheirExclusiveCursorWithoutChangingRecordedFacts(): void
    {
        $fixture = new GraduationFixture();
        $other = $fixture->anotherCandidate();
        $fixture->confirm($fixture->review());
        $other->confirm($other->review());
        $before = $fixture->facts();
        $ids = [$fixture->curriculum->assignment->value, $other->curriculum->assignment->value];
        sort($ids);

        $first = $fixture->service->queue();
        self::assertNull($first['after']);
        self::assertSame($ids, array_column($first['items'], 'pursuit_id'));
        self::assertNull($first['next_after']);
        $following = $fixture->service->queue(new EntityId($ids[0]));
        self::assertSame($ids[0], $following['after']);
        self::assertSame([$ids[1]], array_column($following['items'], 'pursuit_id'));
        self::assertNull($following['next_after']);
        $last = $fixture->service->queue(new EntityId($ids[1]));
        self::assertSame($ids[1], $last['after']);
        self::assertSame([], $last['items']);
        self::assertNull($last['next_after']);
        self::assertSame($before, $fixture->facts());
    }

    public function testUnreviewedCurrentRecordBindsItsSubjectAndChannelWithoutInventingAnAward(): void
    {
        $fixture = new GraduationFixture();
        $before = $fixture->facts();
        $staff = $fixture->current();
        self::assertSame($fixture->curriculum->student->value, $staff['student_id']);
        self::assertSame($fixture->curriculum->assignment->value, $staff['pursuit_id']);
        self::assertSame('staff', $staff['channel']);
        self::assertSame(0, $staff['version']);
        self::assertFalse($staff['ever_awarded']);
        self::assertNull($staff['credential']);
        $student = $fixture->sis->admissions->student($fixture->curriculum->student);
        $fixture->sis->access->actor = $fixture->sis->admissions->person($student->personId)->ownerUserId;
        $owner = $fixture->service->current($student->id, $fixture->curriculum->assignment, 'owner');
        self::assertSame('owner', $owner['channel']);
        self::assertFalse($owner['can_review']);
        self::assertFalse($owner['can_confer']);
        self::assertSame($before, $fixture->facts());
    }

    public function testCandidatePageRejectsACorruptContinuationCandidate(): void
    {
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
        $workflow = new \Tests\Support\WorkflowRecoveryFixture();
        try {
            $this->assertCandidatePageRejectsCorruption(new GraduationFixture(sis: $workflow->sis));
        } finally {
            $workflow->close();
        }
    }

    private function assertCandidatePageRejectsCorruption(GraduationFixture $fixture): void
    {
        $candidates = [$fixture];
        for ($index = 1; $index < 11; $index++) {
            $candidates[] = $fixture->anotherCandidate();
        }
        $ids = [];
        foreach ($candidates as $candidate) {
            $candidate->confirm($candidate->review());
            $ids[] = $candidate->curriculum->assignment->value;
        }
        sort($ids);
        $page = $fixture->service->queue();
        self::assertSame(array_slice($ids, 0, 10), array_column($page['items'], 'pursuit_id'));
        self::assertSame($ids[9], $page['next_after']);
        $fixture->sis->sql->update('sis_graduation_cases', ['source_hash' => str_repeat('0', 64)], [
            'id' => $ids[10],
        ]);
        $before = $fixture->facts();
        try {
            $fixture->service->queue();
            self::fail('The queue returned a continuation for a corrupt candidate.');
        } catch (CorruptHistoryException) {
            self::assertSame($before, $fixture->facts());
        }
    }

    public function testFrozenCredentialPagesRetainTheirCutoffBesideLaterCurrentStateAndOriginalReceipts(): void
    {
        $fixture = new GraduationFixture();
        $original = $fixture->review();
        $receipt = $fixture->confirm($original);
        for ($index = 0; $index < 11; $index++) {
            $fixture->confirm($fixture->review());
        }
        $student = $fixture->curriculum->student;
        $pursuit = $fixture->curriculum->assignment;
        $first = $fixture->service->timeline($student, $pursuit, 'staff');
        self::assertSame(12, $first['through_version']);
        self::assertSame(range(1, 10), array_column($first['items'], 'position'));
        $fixture->confirm($fixture->review('confer'));
        $fixture->confirm($fixture->review('correct', ['title' => 'Fictional corrected award', 'honors' => '']));
        $fixture->confirm($fixture->review('revoke'));
        $before = $fixture->facts();
        $page = $fixture->service->timeline($student, $pursuit, 'staff', $first['next_cursor']);
        self::assertSame($student->value, $page['student_id']);
        self::assertSame($pursuit->value, $page['pursuit_id']);
        self::assertSame(15, $page['current_version']);
        self::assertSame(12, $page['through_version']);
        self::assertSame([11, 12], array_column($page['items'], 'position'));
        self::assertSame([11, 12], array_column($page['items'], 'evaluation_version'));
        self::assertNull($page['next_cursor']);
        self::assertSame(15, $fixture->service->timeline($student, $pursuit, 'staff')['through_version']);
        self::assertSame($receipt, $fixture->confirm($original));
        $current = $fixture->current();
        self::assertTrue($current['ever_awarded']);
        self::assertNull($current['credential']);
        $after = $fixture->facts();
        self::assertCount(count($before['sis_audit']) + 2, $after['sis_audit']);
        unset($before['sis_audit'], $after['sis_audit']);
        self::assertSame($before, $after);
        self::assertStringNotContainsString(
            'Fictional reviewed graduation evidence',
            json_encode($page, JSON_THROW_ON_ERROR)
        );
    }

    public function testLostTimelineAuthorityRollsBackItsRequiredReadAudit(): void
    {
        foreach ([false, true] as $changeActor) {
            $fixture = new GraduationFixture();
            $fixture->confirm($fixture->review());
            $audit = new class ($fixture, $changeActor) implements AuditTrail {
                public function __construct(private GraduationFixture $fixture, private bool $changeActor)
                {
                }

                public function record(EntityId $actor, string $action, EntityId $subject): void
                {
                    $this->fixture->sis->audit->record($actor, $action, $subject);
                    if ($this->changeActor) {
                        $this->fixture->sis->access->actor = EntityId::generate();
                    } else {
                        $this->fixture->sis->access->staff = false;
                    }
                }

                public function forSubject(EntityId $subject): array
                {
                    return [];
                }
            };
            $before = $fixture->facts();
            try {
                $fixture->service($audit)->timeline(
                    $fixture->curriculum->student,
                    $fixture->curriculum->assignment,
                    'staff'
                );
                self::fail('A changed reader received private credential history.');
            } catch (AccessDeniedException) {
                self::assertSame($before, $fixture->facts());
            }
        }
    }
}
