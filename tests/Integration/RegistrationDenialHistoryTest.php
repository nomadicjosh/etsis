<?php

declare(strict_types=1);

namespace Tests\Integration;

use CatalogWorkflowFixture;
use Domain\Registration\Event\RegistrationRequestWasDenied;
use Domain\Registration\Service\RegistrationDenialLedger;
use Domain\Registration\ValueObject\RegistrationBatchSelection;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;

final class RegistrationDenialHistoryTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . "/Support/CatalogWorkflowFixture.php";
    }

    /** @return array{0: \SisFixture, 1: EntityId, 2: object} */
    private function missingPrerequisite(): array
    {
        $f = new CatalogWorkflowFixture();
        $s = $f->sis;
        $student = $s->student()->id;
        $required = $s->section(faculty: $s->access->actor);
        $section = $s->section();
        $s->registration->addPrerequisite($section->courseId, $required->courseId);
        $version = $s->publishCourse($section->courseId);
        $review = $f->bindings()->review($section->id, $version, "Fictional selected course publication.");
        $f->bindings()->commit($section->id, $review["review_token"]);
        return [$s, $student, $section];
    }

    private function refuse(\SisFixture $s, RegistrationBatchSelection $selection, array $review): void
    {
        try {
            $s->registrationBatches()->commit(
                new EntityId($review["operation_id"]),
                $selection,
                $review["revision"],
                $review["review_token"],
            );
            self::fail("A registration with missing prerequisites was accepted.");
        } catch (ValidationException) {
        }
    }

    public function testRefusedConfirmationIsRecordedOnceWithTrustedContextAndNoSeat(): void
    {
        [$s, $student, $section] = $this->missingPrerequisite();
        $selection = new RegistrationBatchSelection($section->id, $student);
        $review = $s->registrationBatches()->review($selection);
        self::assertSame("missing", $review["students"][0]["prerequisites"]["status"]);
        $before = count($s->sql->rows("sis_history_events"));

        $this->refuse($s, $selection, $review);
        $this->refuse($s, $selection, $review);

        self::assertNull($s->registration->enrollment($student, $section->id));
        self::assertSame($before + 1, count($s->sql->rows("sis_history_events")));
        $page = \EventStoreFixture::history($s->connection->queryBuilder())
            ->page(RegistrationDenialLedger::stream($student, $section->id));
        self::assertCount(1, $page->events);
        $stored = $page->events[0];
        self::assertInstanceOf(RegistrationRequestWasDenied::class, $stored->event);
        self::assertSame("command", $stored->context->origin);
        self::assertSame($s->access->actor->value, $stored->context->actor?->value);
        self::assertSame($review["operation_id"], $stored->context->correlation?->value);
        self::assertNull($stored->context->reason);
        self::assertSame("prerequisites_missing", $stored->event->payload()["reason_code"]);

        $read = $s->registrationBatches()->deniedRequests($student, $section->id, true);
        self::assertCount(1, $read["denials"]);
        self::assertSame($review["operation_id"], $read["denials"][0]["operation_id"]);
        self::assertSame("The course prerequisites were not met.", $read["denials"][0]["reason"]);
        self::assertTrue($read["denials"][0]["by_staff"]);
        self::assertArrayNotHasKey("actor_id", $read["denials"][0]);
        $after = count($s->sql->rows("sis_history_events"));
        $s->registrationBatches()->deniedRequests($student, $section->id, true);
        self::assertSame($after, count($s->sql->rows("sis_history_events")), "Reading records nothing.");
    }

    public function testAnotherStudentOrSectionHasItsOwnHistoryAndAcceptedRegistrationsRecordNoDenial(): void
    {
        [$s, $student, $section] = $this->missingPrerequisite();
        $selection = new RegistrationBatchSelection($section->id, $student);
        $this->refuse($s, $selection, $s->registrationBatches()->review($selection));

        $other = $s->student()->id;
        self::assertSame([], $s->registrationBatches()->deniedRequests($other, $section->id, true)["denials"]);

        $open = $s->section();
        $openSelection = new RegistrationBatchSelection($open->id, $student);
        $review = $s->registrationBatches()->review($openSelection);
        $s->registrationBatches()->commit(
            new EntityId($review["operation_id"]),
            $openSelection,
            $review["revision"],
            $review["review_token"],
        );
        self::assertNotNull($s->registration->enrollment($student, $open->id));
        self::assertSame([], $s->registrationBatches()->deniedRequests($student, $open->id, true)["denials"]);
        self::assertCount(1, $s->registrationBatches()->deniedRequests($student, $section->id, true)["denials"]);
    }

    public function testOwnerSeesTheirOwnDenialsAndAnotherAccountIsRefused(): void
    {
        [$s, $student, $section] = $this->missingPrerequisite();
        $selection = new RegistrationBatchSelection($section->id, $student);
        $this->refuse($s, $selection, $s->registrationBatches()->review($selection));
        $owner = $s->registrationBatches()->deniedRequests($student, $section->id, false);
        self::assertSame("prerequisites_missing", $owner["denials"][0]["reason_code"]);
        $s->access->actor = $s->user();
        $this->expectException(AccessDeniedException::class);
        $s->registrationBatches()->deniedRequests($student, $section->id, false);
    }
}
