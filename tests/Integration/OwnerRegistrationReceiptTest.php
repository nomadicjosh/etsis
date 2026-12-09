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
}
