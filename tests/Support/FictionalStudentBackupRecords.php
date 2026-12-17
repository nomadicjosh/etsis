<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;
use Domain\Advising\Service\AdvisingAppointmentService;
use Domain\Gradebook\Service\ClosedAttemptMarks;
use Domain\Person\ValueObject\ReceivedDirectoryPrivacyRequest;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Restriction;
use EventStoreFixture;
use Infrastructure\Communications\DefuseMessageCipher;
use Infrastructure\Persistence\Repository\SqlGradebookRepository;
use Infrastructure\Persistence\Repository\SqlRestrictionRepository;
use PHPUnit\Framework\Assert;
use Qubus\Config\Collection;
use Qubus\Expressive\Connection\PdoConnection;
use SisFixture;

final class FictionalStudentBackupRecords
{
    /** Exercise only recoverable fictional decisions and leave unresolved records intact. */
    public static function record(SisFixture $source): Closure
    {
        require_once __DIR__ . '/DirectoryPrivacyFixture.php';
        require_once __DIR__ . '/AdvisingAvailabilityFixture.php';
        require_once __DIR__ . '/AdvisingRecoveryServices.php';
        $actor = $source->access->actor;
        $student = $source->student();
        $section = $source->section();
        $enrollment = $source->service->register($student->id, $section->id)->id;
        $mark = EntityId::generate();
        $pendingMark = EntityId::generate();
        if (!$source->sql->tableExists('sis_attendance_unassigned')) {
            $source->sql->execute(
                'CREATE TABLE sis_attendance_unassigned AS SELECT id, section_id, student_id, held_on, status, version '
                . 'FROM sis_attendance WHERE 1=0'
            );
        }
        foreach ([$mark, $pendingMark] as $archived) {
            $source->sql->insert('sis_attendance_unassigned', [
                'id' => $archived->value, 'section_id' => $section->id->value, 'student_id' => $student->id->value,
                'held_on' => $source->clock->now()->format('Y-m-d'), 'status' => 'late', 'version' => 1,
            ]);
        }
        $archive = self::archivedMarks($source);
        $kind = 'unassigned_attendance';
        $scope = [$student->id, $section->id, $enrollment, $kind, $mark];
        $comparison = $archive->compare(...$scope, version: 1);
        $attribution = new EntityId($comparison['attribution_operation_id']);
        $archive->attribute(
            ...$scope,
            version: 1,
            operation: $attribution,
            sourceHash: $comparison['source_hash'],
            evidence: 'Fictional retained attendance register',
            reason: 'The fictional attendance record identifies this registration.',
            verified: true,
        );
        $originalMark = $archive->attributionReceipt(...$scope, operation: $attribution);

        $verified = EntityId::generate();
        $pending = EntityId::generate();
        $restrictions = new SqlRestrictionRepository($source->sql);
        foreach ([$verified, $pending] as $restriction) {
            $restrictions->add(new Restriction(
                $restriction,
                $student->personId,
                'FERPA',
                0,
                new DateRange($source->clock->now()->modify('-1 day')),
            ));
        }
        $privacy = DirectoryPrivacyFixture::staff($source);
        $context = $privacy->context($student->id);
        $request = ReceivedDirectoryPrivacyRequest::from($context + [
            'action' => 'hold_verified', 'received_on' => $context['today'], 'target_operation_id' => null,
            'method' => 'institution_record', 'evidence_reference' => 'Fictional retained restriction decision',
            'policy_reference' => 'Fictional institution policy',
            'reason' => 'The fictional decision identifies this hold.',
            'verified' => true, 'legacy_restriction_id' => $verified->value,
            'legacy_restriction_revision' => $context['legacy_restriction_revisions'][$verified->value],
        ]);
        $review = $privacy->review($student->id, $request);
        $accepted = $privacy->confirm($student->id, $request, $review['review_token']);
        $originalHold = $privacy->decisionReceipt($student->id, $request->operation);

        $availability = new AdvisingAvailabilityFixture($source);
        $advisee = $availability->appointments;
        $window = new EntityId($availability->offer()['id']);
        $appointment = EntityId::generate();
        $cancellation = EntityId::generate();
        $meeting = [$advisee->student, $advisee->pursuit];
        $bookingScope = [...$meeting, $appointment];
        $cancellationScope = [...$meeting, 'owner', $appointment, $cancellation];
        $booking = [...$bookingScope, $window, 0, '2026-08-11T10:00'];
        $source->access->actor = $advisee->owner;
        $source->access->staff = false;
        $appointments = $availability->appointments->service();
        $booked = $appointments->book(...$booking);
        $appointments->act(
            ...$cancellationScope,
            action: 'cancel',
            version: 0,
            time: null,
            message: 'Fictional cancellation.'
        );
        $originalBooking = $appointments->bookingReceipt(...$bookingScope);
        $originalCancellation = $appointments->actionReceipt(...$cancellationScope);
        $readAppointment = static function (AdvisingAppointmentService $service) use ($meeting, $appointment): array {
            $page = $service->listing(...$meeting, channel: 'owner', finished: true, selected: $appointment);
            return array_diff_key($page['items'][0], ['new_operation' => true]);
        };
        $appointmentHistory = $readAppointment($appointments);
        Assert::assertSame('cancelled', $appointmentHistory['status']);
        Assert::assertSame(['schedule', 'cancel'], array_column($appointmentHistory['changes'], 'action'));
        $source->access->actor = $actor;
        $source->access->staff = true;
        $digest = EventStoreFixture::historyDigest($source->sql);
        $tables = ['sis_attendance_unassigned', 'sis_enrollments', 'sis_academic_credits',
            'sis_restrictions', 'sis_student_accounts', 'sis_advising_appointments'];
        $facts = array_map($source->sql->rows(...), $tables);

        return static function (SisFixture $copy) use (
            $scope,
            $attribution,
            $originalMark,
            $student,
            $section,
            $enrollment,
            $kind,
            $pendingMark,
            $originalHold,
            $request,
            $accepted,
            $review,
            $pending,
            $advisee,
            $originalBooking,
            $bookingScope,
            $originalCancellation,
            $cancellationScope,
            $booked,
            $booking,
            $appointmentHistory,
            $readAppointment,
            $facts,
            $tables,
            $digest,
        ): void {
            $restoredArchive = self::archivedMarks($copy);
            Assert::assertSame($originalMark, $restoredArchive->attributionReceipt(...$scope, operation: $attribution));
            $unassigned = $restoredArchive->compare($student->id, $section->id, $enrollment, $kind, $pendingMark, 1);
            Assert::assertNull($unassigned['attribution']);
            $restoredPrivacy = DirectoryPrivacyFixture::staff($copy);
            Assert::assertSame($originalHold, $restoredPrivacy->decisionReceipt($student->id, $request->operation));
            Assert::assertSame($accepted, $restoredPrivacy->confirm($student->id, $request, $review['review_token']));
            Assert::assertSame([$pending->value], $restoredPrivacy->context($student->id)['pending_legacy_holds']);
            $copy->access->actor = $advisee->owner;
            $copy->access->staff = false;
            $restoredAppointments = new AdvisingRecoveryServices($copy)->appointments();
            Assert::assertSame($originalBooking, $restoredAppointments->bookingReceipt(...$bookingScope));
            Assert::assertSame($originalCancellation, $restoredAppointments->actionReceipt(...$cancellationScope));
            Assert::assertSame($booked, $restoredAppointments->book(...$booking));
            Assert::assertSame($appointmentHistory, $readAppointment($restoredAppointments));
            foreach ($tables as $index => $table) {
                Assert::assertEqualsCanonicalizing($facts[$index], $copy->sql->rows($table), $table);
            }
            Assert::assertSame($digest, EventStoreFixture::historyDigest($copy->sql));
        };
    }

    public static function open(PdoConnection $connection, string $files, EntityId $actor): SisFixture
    {
        $config = Collection::factory([]);
        $config->setConfigKey('event_history', [
            'active_key_id' => 'v1',
            'keys' => json_decode(file_get_contents($files . '/event-keys.json'), true, flags: JSON_THROW_ON_ERROR),
        ]);
        $config->setConfigKey('app', ['crypto_key' => file_get_contents($files . '/.enc.key')]);
        EventStoreFixture::shareConfig($connection->queryBuilder(), $config);
        return new SisFixture($connection, initialize: false, actor: $actor, cipher: new DefuseMessageCipher($config));
    }

    private static function archivedMarks(SisFixture $s): ClosedAttemptMarks
    {
        $history = EventStoreFixture::history($s->connection->queryBuilder());
        return new ClosedAttemptMarks(
            new SqlGradebookRepository($s->sql),
            $s->registration,
            $s->enrollmentLedger(),
            $s->academicCredits(),
            $s->access,
            $s->transactions,
            $s->audit,
            $history,
            $history,
            $s->clock,
        );
    }
}
