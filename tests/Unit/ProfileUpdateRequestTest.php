<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\Person\ProfileUpdateRequest;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;

final class ProfileUpdateRequestTest extends TestCase
{
    public function testRetainedUtcDatesDoNotAcquireTheServersDaylightSavingGap(): void
    {
        $timezone = date_default_timezone_get();
        date_default_timezone_set('America/Los_Angeles');
        try {
            $request = ProfileUpdateRequest::create(
                EntityId::generate(),
                EntityId::generate(),
                EntityId::generate(),
                EntityId::generate(),
                'contact',
                'Fictional instructions.',
                '2026-03-08T02:30:00Z'
            );
            self::assertSame($request->facts(), ProfileUpdateRequest::restore($request->facts())->facts());
            self::assertSame(['profile_request' => '[private working request]'], $request->__debugInfo());
        } finally {
            date_default_timezone_set($timezone);
        }
    }

    public function testRequestsSavedBeforeOwnersCouldRaiseThemRestoreAsStaffRaised(): void
    {
        $request = ProfileUpdateRequest::create(
            EntityId::generate(),
            EntityId::generate(),
            EntityId::generate(),
            EntityId::generate(),
            'identity',
            'Fictional instructions.',
            '2026-12-01T10:00:00Z'
        );
        $owner = new EntityId($request->facts()['owner_user_id']);
        $request->change('respond', $owner, 0, 'Fictional reply.', '2026-12-02T10:00:00Z');
        $legacy = $request->facts();
        unset($legacy['origin']);
        self::assertCount(14, $legacy);
        $restored = ProfileUpdateRequest::restore($legacy);
        self::assertSame('staff', $restored->facts()['origin']);
        self::assertSame($request->facts(), $restored->facts());
        $tampered = $request->facts();
        $tampered['origin'] = 'office';
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        ProfileUpdateRequest::restore($tampered);
    }

    public function testAnOwnerRaisedRequestStartsReadyForStaffAndOnlyStaffResolveIt(): void
    {
        $owner = EntityId::generate();
        $request = ProfileUpdateRequest::ask(
            EntityId::generate(),
            EntityId::generate(),
            $owner,
            'identity',
            'Fictional: my family name is missing an accent.',
            '2026-12-01T10:00:00Z'
        );
        $facts = $request->facts();
        self::assertSame(['owner', 'responded', 0, null], [$facts['origin'], $facts['status'], $facts['version'],
            $facts['instructions']]);
        self::assertSame('Fictional: my family name is missing an accent.', $facts['response']);
        self::assertSame('owner', $request->view()['origin']);
        self::assertSame($facts, ProfileUpdateRequest::restore($facts)->facts());
        try {
            $request->change('respond', $owner, 0, 'Fictional second message.', '2026-12-01T11:00:00Z');
            self::fail('An owner-raised request accepted an owner reply.');
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
        }
        $request->change('close', EntityId::generate(), 0, 'Fictional: corrected.', '2026-12-02T10:00:00Z');
        self::assertSame(['closed', 1], [$request->facts()['status'], $request->facts()['version']]);
        self::assertSame($request->facts(), ProfileUpdateRequest::restore($request->facts())->facts());
        foreach (['contact', 'addresses', 'emergency_contacts', 'education'] as $area) {
            try {
                ProfileUpdateRequest::ask(
                    EntityId::generate(),
                    EntityId::generate(),
                    $owner,
                    $area,
                    'Fictional.',
                    '2026-12-01T10:00:00Z',
                );
                self::fail('An owner raised a request for an area they edit themselves.');
            } catch (\Domain\Shared\Exception\ValidationException) {
            }
        }
        $forged = $facts;
        $forged['receipts']['ask']['actor_id'] = EntityId::generate()->value;
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        ProfileUpdateRequest::restore($forged);
    }
}
