<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Admissions\AdmissionApplication;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use SisFixture;

final class AdmissionTimelineReadTest extends TestCase
{
    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
    }

    private function application(SisFixture $fixture): AdmissionApplication
    {
        $person = $fixture->legacyPerson($fixture->user(), 'Fictional', 'Applicant');
        return $fixture->submissionService()->apply(
            EntityId::generate(),
            $person->id,
            $fixture->program,
            $fixture->term
        );
    }

    public function testCurrentMetadataRemainsSeparateFromFrozenCuratedEntriesWithoutNewFacts(): void
    {
        $fixture = new SisFixture();
        $application = $this->application($fixture);
        $service = $fixture->decisionService();
        $review = $service->review($application->id, true, 'Fictional initial acceptance.');
        $original = $service->commit($application->id, $review['review_token']);
        $corrections = $fixture->correctionService();
        for ($index = 0; $index < 10; $index++) {
            $change = $corrections->review($application->id, $index % 2 !== 0, 'Fictional reviewed correction.');
            $corrections->commit($application->id, $change['review_token']);
        }
        $first = $service->history($application->id);
        self::assertSame($application->id->value, $first['application_id']);
        self::assertSame(11, $first['current_version']);
        self::assertSame(12, $first['through_version']);
        self::assertSame(range(1, 10), array_column($first['items'], 'position'));
        self::assertNotNull($first['next_cursor']);
        $change = $corrections->review($application->id, false, 'Fictional later decision.');
        $corrections->commit($application->id, $change['review_token']);
        $facts = $fixture->sql->rows('sis_history_events');
        $later = $service->history($application->id, $first['next_cursor']);
        self::assertSame(12, $later['current_version']);
        self::assertSame('rejected', $later['current_status']);
        self::assertSame(12, $later['through_version']);
        self::assertSame([11, 12], array_column($later['items'], 'position'));
        self::assertNull($later['next_cursor']);
        self::assertSame(13, $service->history($application->id)['through_version']);
        self::assertSame($original, $service->commit($application->id, $review['review_token']));
        self::assertSame($facts, $fixture->sql->rows('sis_history_events'));
        $display = json_encode($later, JSON_THROW_ON_ERROR);
        foreach (['Fictional later decision.', 'actor_id', 'reason', 'encrypted_payload'] as $private) {
            self::assertStringNotContainsString($private, $display);
        }
    }

    public function testAuthorityLostAfterTheLockedSourceReadRefusesTheTimeline(): void
    {
        $this->assertFinalAuthority(false);
    }

    public function testActorChangedAfterTheLockedSourceReadRefusesTheTimeline(): void
    {
        $this->assertFinalAuthority(true);
    }

    private function assertFinalAuthority(bool $changeActor): void
    {
        $fixture = new SisFixture();
        $application = $this->application($fixture);
        $service = $fixture->decisionService();
        $review = $service->review($application->id, true, 'Fictional recorded acceptance before history reading.');
        $service->commit($application->id, $review['review_token']);
        $application = $fixture->admissions->application($application->id);
        $fixture->access->staff = false;
        $fixture->access->grants = ['sis:admissions:manage'];
        $reads = 0;
        $repository = $this->createMock(AdmissionsRepository::class);
        $repository->method('application')->willReturnCallback(
            static function () use ($fixture, $application, $changeActor, &$reads): AdmissionApplication {
                if (++$reads === 2) {
                    if ($changeActor) {
                        $fixture->access->actor = EntityId::generate();
                    } else {
                        $fixture->access->grants = [];
                    }
                }
                return $application;
            }
        );
        $repository->expects(self::once())->method('lockPerson');
        $repository->expects(self::once())->method('lockApplication');
        $facts = $fixture->sql->rows('sis_history_events');
        try {
            $fixture->decisionService(repository: $repository)->history($application->id);
            self::fail('A changed reader received private application history.');
        } catch (AccessDeniedException) {
            self::assertSame($facts, $fixture->sql->rows('sis_history_events'));
        }
    }
}
