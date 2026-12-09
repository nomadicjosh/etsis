<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Registration\ValueObject\RegistrationBatchSelection;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use SisFixture;

final class OwnerRegistrationReceiptTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
    }

    public function testOnlyTheCurrentSubmittingOwnerCanReadAnExactSingleRegistrationReceipt(): void
    {
        $sis = new SisFixture();
        $actor = $sis->access->actor;
        $student = $sis->student($actor)->id;
        $colleague = $sis->student()->id;
        $service = $sis->registrationBatches();
        $section = $sis->section()->id;
        $single = new RegistrationBatchSelection($section, $student);
        $review = $service->review($single, false);
        $reference = new EntityId($review['operation_id']);
        $saved = $service->commit($reference, $single, $review['revision'], $review['review_token'], false);
        $group = new RegistrationBatchSelection($sis->section()->id, $student, $colleague);
        $groupReview = $service->review($group, true);
        $groupReference = new EntityId($groupReview['operation_id']);
        $service->commit($groupReference, $group, $groupReview['revision'], $groupReview['review_token'], true);
        $events = $sis->sql->rows('sis_history_events');
        self::assertSame($saved, $service->ownerReceipt($student, $reference));
        try {
            $service->ownerReceipt($student, $groupReference);
            self::fail('A single-registration lookup must not return a multi-student receipt.');
        } catch (RecordNotFoundException) {
            $sis->access->actor = $sis->user();
        }
        $this->expectException(AccessDeniedException::class);
        try {
            $service->ownerReceipt($student, $reference);
        } finally {
            self::assertSame($events, $sis->sql->rows('sis_history_events'));
        }
    }

    public function testStaffSingleReceiptIsScopedAndNeverReturnsAGroup(): void
    {
        $sis = new SisFixture();
        $actor = $sis->access->actor;
        $student = $sis->student()->id;
        $colleague = $sis->student()->id;
        $service = $sis->registrationBatches();
        $single = new RegistrationBatchSelection($sis->section()->id, $student);
        $review = $service->review($single, true);
        $reference = new EntityId($review['operation_id']);
        $saved = $service->commit($reference, $single, $review['revision'], $review['review_token'], true);
        $group = new RegistrationBatchSelection($sis->section()->id, $student, $colleague);
        $groupReview = $service->review($group, true);
        $groupReference = new EntityId($groupReview['operation_id']);
        $service->commit($groupReference, $group, $groupReview['revision'], $groupReview['review_token'], true);
        $events = $sis->sql->rows('sis_history_events');
        self::assertSame($saved, $service->staffSingleReceipt($student, $reference));
        try {
            $service->staffSingleReceipt($student, $groupReference);
            self::fail('A group must not match the single-registration receipt type.');
        } catch (RecordNotFoundException) {
            $sis->access->actor = $sis->user();
        }
        try {
            $service->staffSingleReceipt($student, $reference);
            self::fail('A different registrar must not read the receipt.');
        } catch (RecordNotFoundException) {
            $sis->access->actor = $actor;
            $sis->access->staff = false;
        }
        $this->expectException(AccessDeniedException::class);
        try {
            $service->staffSingleReceipt($student, $reference);
        } finally {
            self::assertSame($events, $sis->sql->rows('sis_history_events'));
        }
    }
}
