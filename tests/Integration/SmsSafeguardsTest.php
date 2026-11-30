<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Enum\CampaignChannel;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use PHPUnit\Framework\TestCase;
use Tests\Support\SmsFixture;

final class SmsSafeguardsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SmsFixture.php';
    }

    private function queued(SmsFixture $f): array
    {
        $on = $f->verify();
        $f->asStaff();
        $message = $f->campaigns()->create('Fictional update', 'Sign in to your account.', CampaignChannel::Sms);
        $review = $f->campaigns()->reviewRecipients($message->id, [$f->owner], 0);
        $deliveries = $f->campaigns()->queue($message->id, [$f->owner], 0, $review['sms_review']);
        return [$message->id, $deliveries[0], $on];
    }

    public function testSettingsReviewsBindTheActorVersionAndExpiryWithoutDisclosingTokens(): void
    {
        $f = new SmsFixture();
        $before = $f->records->settings();
        $input = $f->input();
        $input['sender_label'] = 'Revised fictional name';
        $review = $f->settings()->review($input, 1, true);
        self::assertStringNotContainsString($input['auth_token'], json_encode($review));
        self::assertStringNotContainsString($input['auth_token'], json_encode($before));
        self::assertSame($before, $f->records->settings());
        $f->asOwner();
        try {
            $f->settings()->confirm($review['review_token']);
            self::fail('An owner applied staff settings.');
        } catch (AccessDeniedException) {
            self::assertSame($before, $f->records->settings());
        }
        $f->asStaff();
        $f->sis->clock->time = $f->sis->clock->time->modify('+1201 seconds');
        try {
            $f->settings()->confirm($review['review_token']);
            self::fail('An expired review was applied.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $f->records->settings());
        }
        $input['auth_token'] = '';
        $f->configure($input);
        self::assertSame($f->input()['auth_token'], $f->settings()->configuration()['config']['auth_token']);
        self::assertSame([], $f->starts);
        self::assertSame([], $f->sent);
    }

    public function testRequiredAuditFailureRollsBackBeforeVerificationAndConfigurationEffects(): void
    {
        $f = new SmsFixture();
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willThrowException(new \RuntimeException('Fictional audit unavailable.'));
        $f->asOwner();
        try {
            $f->preferences($audit)->start($f->person, 0, '+15005550006', true);
            self::fail('A verification started without audit.');
        } catch (\RuntimeException) {
            self::assertNull($f->records->preference($f->person));
            self::assertSame([], $f->starts);
            self::assertSame(0, (int) $f->records->settings()['verify_count']);
        }
        $f->asStaff();
        $before = $f->records->settings();
        $review = $f->settings($audit)->review($f->input(), 1, true);
        try {
            $f->settings($audit)->confirm($review['review_token']);
            self::fail('Configuration survived an audit failure.');
        } catch (\RuntimeException) {
            self::assertSame($before, $f->records->settings());
        }
    }

    public function testIncorrectCodesAndNumberChangesCannotBypassVerificationBudgets(): void
    {
        $f = new SmsFixture();
        $f->asOwner();
        $pending = $f->preferences()->start($f->person, 0, '+15005550006', true);
        $f->approved = false;
        for ($i = 0; $i < 5; ++$i) {
            $pending = $f->preferences()->confirm($f->person, $pending['version'], '000000', true);
            self::assertFalse($pending['enabled']);
        }
        try {
            $f->preferences()->confirm($f->person, $pending['version'], '000000', true);
            self::fail('A sixth check reached the provider.');
        } catch (\DomainException) {
            self::assertCount(5, $f->checks);
        }
        for ($i = 0; $i < 2; ++$i) {
            $f->sis->clock->time = $f->sis->clock->time->modify('+61 seconds');
            $pending = $f->preferences()->start($f->person, $pending['version'], '+15005550007', true);
        }
        $f->sis->clock->time = $f->sis->clock->time->modify('+61 seconds');
        try {
            $f->preferences()->start($f->person, $pending['version'], '+15005550008', true);
            self::fail('Changing the number bypassed the hourly request budget.');
        } catch (\DomainException) {
            self::assertCount(3, $f->starts);
        }
    }

    public function testDisabledServicesAndExpiredConsentStopClaimsWithoutRewritingOriginalEvidence(): void
    {
        $f = new SmsFixture();
        [$id, $delivery] = $this->queued($f);
        $receipt = $f->records->delivery($delivery);
        $input = $f->input();
        $input['enabled'] = false;
        $f->configure($input);
        try {
            $f->campaigns()->dispatch($delivery, $id, 1, 0);
            self::fail('A disabled service sent a text.');
        } catch (\DomainException) {
            self::assertSame([], $f->sent);
        }
        $f->configure();
        $f->sis->clock->time = $f->sis->clock->time->modify('+91 days');
        try {
            $f->campaigns()->dispatch($delivery, $id, 1, 0);
            self::fail('Expired consent was used.');
        } catch (\DomainException) {
            self::assertSame([], $f->sent);
            self::assertSame($receipt, $f->records->delivery($delivery));
            self::assertSame('queued', $f->sis->sql->one('sis_deliveries', ['id' => $delivery->value])['status']);
        }
        $evidence = $f->settings()->open($receipt['protected_data']);
        self::assertSame($f->owner->value, $evidence['consent']['owner_user_id']);
        self::assertSame($f->person->value, $evidence['consent']['person_id']);
        self::assertArrayNotHasKey('phone', $evidence['consent']);
    }

    public function testStaffCanStopAnInactiveAccountAndReleasedNumbersCanBeVerifiedByANewOwner(): void
    {
        $f = new SmsFixture();
        $on = $f->verify();
        $oldPerson = $f->person;
        $f->sis->sql->update('users', ['sign_in_enabled' => 0], ['user_id' => $f->owner->value]);
        $f->asStaff();
        self::assertFalse($f->preferences()->view($oldPerson)['enabled']);
        self::assertFalse($f->preferences()->stop($oldPerson, $on['version'])['enabled']);
        $f->owner = $f->sis->user();
        $f->person = $f->sis->legacyPerson($f->owner, 'Fictional', 'New owner')->id;
        self::assertTrue($f->verify()['enabled']);
        self::assertSame('off', $f->records->preference($oldPerson)['state']);
        self::assertNull($f->records->preference($oldPerson)['protected_data']);
    }

    public function testIndependentSendAuthorityAndUnicodeSizeAreEnforcedBeforeAnyClaim(): void
    {
        $f = new SmsFixture();
        [$id, $delivery] = $this->queued($f);
        $f->sis->access->staff = false;
        $f->sis->access->grants = ['sis:communications:manage', 'sis:person:manage'];
        try {
            $f->campaigns()->dispatch($delivery, $id, 1, 0);
            self::fail('Email authority granted text delivery.');
        } catch (AccessDeniedException) {
            self::assertSame([], $f->sent);
            self::assertSame('queued', $f->sis->sql->one('sis_deliveries', ['id' => $delivery->value])['status']);
        }
        $f->asStaff();
        try {
            $f->campaigns()->create('Fictional long text', str_repeat('😀', 100), CampaignChannel::Sms);
            self::fail('An oversized Unicode text was stored.');
        } catch (\InvalidArgumentException) {
            self::assertCount(1, $f->sis->sql->rows('sis_campaigns'));
        }
    }

    public function testAbandonedChallengesExpireWithoutTransferringConsentOrResettingBudgets(): void
    {
        $f = new SmsFixture();
        $oldPerson = $f->person;
        $f->asOwner();
        $f->preferences()->start($oldPerson, 0, '+15005550006', true);
        $f->owner = $f->sis->user();
        $f->person = $f->sis->legacyPerson($f->owner, 'Fictional', 'Next reader')->id;
        try {
            $f->verify();
            self::fail('An unexpired challenge was taken over.');
        } catch (\DomainException) {
            self::assertCount(1, $f->starts);
            self::assertNull($f->records->preference($f->person));
        }
        $f->sis->clock->time = $f->sis->clock->time->modify('+601 seconds');
        self::assertTrue($f->verify()['enabled']);
        $expired = $f->records->preference($oldPerson);
        self::assertSame('off', $expired['state']);
        self::assertNull($expired['protected_data']);
        self::assertNull($expired['consent_id']);
        self::assertSame(1, (int) $expired['verify_count']);
        self::assertCount(2, $f->starts);
        self::assertCount(1, $f->checks);
        self::assertSame([], $f->sent);
    }

    public function testProviderStatusIsIdempotentMonotoneAndNeverRewritesStudentOrSendDecisions(): void
    {
        $f = new SmsFixture();
        [$id, $delivery] = $this->queued($f);
        $history = $f->sis->sql->rows('sis_history_events');
        $f->campaigns()->dispatch($delivery, $id, 1, 0);
        $fields = ['AccountSid' => $f->input()['account_sid'],
            'MessagingServiceSid' => $f->input()['messaging_service_sid'],
            'MessageSid' => 'SM' . str_repeat('f', 32), 'MessageStatus' => 'delivered', 'To' => '+15005550006'];
        $f->webhook()->receive('status', $delivery, $fields, $f->signature('status', $delivery, $fields));
        $before = $f->records->delivery($delivery);
        $f->webhook()->receive('status', $delivery, $fields, $f->signature('status', $delivery, $fields));
        self::assertSame($before, $f->records->delivery($delivery));
        $fields['MessageStatus'] = 'sent';
        $f->webhook()->receive('status', $delivery, $fields, $f->signature('status', $delivery, $fields));
        self::assertSame($before, $f->records->delivery($delivery));
        $fields['MessageStatus'] = 'failed';
        $f->webhook()->receive('status', $delivery, $fields, $f->signature('status', $delivery, $fields));
        self::assertSame('delivered', $f->sms()->status($delivery));
        self::assertSame('needs_review', $f->campaigns()->show($id)['sms_receipts'][$delivery->value]);
        self::assertSame('sent', $f->sis->sql->one('sis_deliveries', ['id' => $delivery->value])['status']);
        self::assertCount(1, $f->sent);
        self::assertSame($history, $f->sis->sql->rows('sis_history_events'));
    }

    public function testRotatedTokensAcceptLateCallbacksOnlyDuringTheBoundedGracePeriod(): void
    {
        $f = new SmsFixture();
        $f->verify();
        $input = $f->input();
        $input['auth_token'] = str_repeat('2', 32);
        $f->configure($input);
        $fields = ['AccountSid' => $input['account_sid'], 'MessagingServiceSid' => $input['messaging_service_sid'],
            'MessageSid' => 'SM' . str_repeat('1', 32), 'OptOutType' => 'START', 'From' => '+15005550006'];
        $signature = $f->signature('inbound', null, $fields);
        $f->webhook()->receive('inbound', null, $fields, $signature);
        self::assertTrue($f->preferences()->view($f->person)['enabled']);
        $f->sis->clock->time = $f->sis->clock->time->modify('+86401 seconds');
        $this->expectException(AccessDeniedException::class);
        $f->webhook()->receive('inbound', null, $fields, $signature);
    }
}
