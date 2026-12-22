<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Communications\Enum\CampaignChannel;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use PHPUnit\Framework\TestCase;
use Tests\Support\SmsFixture;

final class SmsMessagingTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SmsFixture.php';
    }

    public function testVerifiedOwnerConsentIsMaskedProtectedAndSeparateFromPersonHistory(): void
    {
        $f = new SmsFixture();
        $history = $f->sis->sql->rows('sis_history_events');
        $f->asOwner();
        self::assertFalse($f->preferences()->view($f->person)['enabled']);
        $pending = $f->preferences()->start($f->person, 0, '+15005550006', true);
        self::assertSame('pending', $pending['state']);
        self::assertFalse($pending['enabled']);
        self::assertSame('•••• 0006', $pending['phone_mask']);
        $confirmed = $f->preferences()->confirm($f->person, $pending['version'], '123456', true);
        self::assertTrue($confirmed['enabled']);
        self::assertCount(1, $f->starts);
        self::assertCount(1, $f->checks);
        $raw = json_encode($f->sis->sql->rows('sis_sms_preferences'), JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('+15005550006', $raw);
        self::assertStringNotContainsString('123456', $raw);
        self::assertStringNotContainsString(
            '123456',
            $f->sis->dropCipher->open($f->records->preference($f->person)['protected_data'])
        );
        self::assertSame($history, $f->sis->sql->rows('sis_history_events'));
        $off = $f->preferences()->stop($f->person, $confirmed['version']);
        self::assertFalse($off['enabled']);
        self::assertNull($off['phone_mask']);
        self::assertNull($f->records->preference($f->person)['protected_data']);
    }

    public function testTheBusRecordsConsentAndTheMaskedViewMatchesEachReply(): void
    {
        require_once dirname(__DIR__) . '/Support/ServiceBuses.php';
        $f = new SmsFixture();
        $f->asOwner();
        $service = $f->preferences();
        $buses = new \ServiceBuses($service);
        $view = fn (): array => $buses->queries()->execute(
            new \Domain\Communications\Query\SmsPreferencesQuery($f->person),
        );
        $buses->commands()->execute(new \Domain\Communications\Command\StartSmsVerificationCommand(
            $f->person,
            0,
            '+15005550006',
            true,
        ));
        $pending = $view();
        self::assertSame('pending', $pending['state']);
        self::assertSame('•••• 0006', $pending['phone_mask']);
        $buses->commands()->execute(new \Domain\Communications\Command\ConfirmSmsVerificationCommand(
            $f->person,
            $pending['version'],
            '123456',
            true,
        ));
        $audit = $f->sis->sql->rows('sis_audit', [], 500);
        $confirmed = $view();
        self::assertTrue($confirmed['enabled']);
        self::assertSame($audit, $f->sis->sql->rows('sis_audit', [], 500));
        self::assertStringNotContainsString('+15005550006', json_encode($confirmed, JSON_THROW_ON_ERROR));
        self::assertCount(1, $f->starts);
        $buses->commands()->execute(
            new \Domain\Communications\Command\StopSmsConsentCommand($f->person, $confirmed['version']),
        );
        self::assertSame($service->stop($f->person, $confirmed['version'] + 1), $view());
        self::assertFalse($view()['enabled']);
    }

    public function testStaffCanStopButCannotVerifyOrOptInSomeoneElse(): void
    {
        $f = new SmsFixture();
        $on = $f->verify();
        $f->asStaff();
        foreach (['start', 'confirm'] as $action) {
            try {
                if ($action === 'start') {
                    $f->preferences()->start($f->person, $on['version'], '+15005550006', true);
                } else {
                    $f->preferences()->confirm($f->person, $on['version'], '123456', true);
                }
                self::fail('Staff opted in another person.');
            } catch (AccessDeniedException) {
                self::assertTrue($f->preferences()->view($f->person)['enabled']);
            }
        }
        self::assertFalse($f->preferences()->view($f->person)['own']);
        self::assertFalse($f->preferences()->stop($f->person, $on['version'])['enabled']);
    }

    public function testCodesConsentExpectedVersionAndVerificationRateAreEnforcedBeforeExternalRequests(): void
    {
        $f = new SmsFixture();
        $f->asOwner();
        foreach ([['5550006', true], ['+15005550006', false], ['+445005550006', true]] as [$phone, $request]) {
            try {
                $f->preferences()->start($f->person, 0, $phone, $request);
                self::fail('Invalid verification request accepted.');
            } catch (\InvalidArgumentException) {
                self::assertSame([], $f->starts);
            }
        }
        $pending = $f->preferences()->start($f->person, 0, '+15005550006', true);
        try {
            $f->preferences()->start($f->person, $pending['version'], '+15005550007', true);
            self::fail('Verification cooldown was bypassed by changing the number.');
        } catch (\DomainException) {
            self::assertCount(1, $f->starts);
        }
        try {
            $f->preferences()->confirm($f->person, $pending['version'], '123456', false);
            self::fail('Consent was inferred from verification.');
        } catch (\InvalidArgumentException) {
            self::assertSame([], $f->checks);
        }
        $f->approved = false;
        $bad = $f->preferences()->confirm($f->person, $pending['version'], '000000', true);
        self::assertFalse($bad['enabled']);
        self::assertSame('pending', $bad['state']);
        $this->expectException(ConcurrentModificationException::class);
        $f->preferences()->confirm($f->person, $pending['version'], '123456', true);
    }

    public function testUncertainVerificationNeverAutomaticallyResendsOrEnablesConsent(): void
    {
        $f = new SmsFixture();
        $f->asOwner();
        $f->failStart = true;
        $unknown = $f->preferences()->start($f->person, 0, '+15005550006', true);
        self::assertSame('starting', $unknown['state']);
        self::assertFalse($unknown['enabled']);
        self::assertStringNotContainsString('FICTIONAL PROVIDER SECRET', json_encode($unknown));
        self::assertCount(1, $f->starts);
        $f->preferences()->view($f->person);
        self::assertCount(1, $f->starts);
    }

    private function queued(SmsFixture $f): array
    {
        $f->verify();
        $f->asStaff();
        $message = $f->campaigns()->create('Registration update', 'Check your campus account.', CampaignChannel::Sms);
        $review = $f->campaigns()->reviewRecipients($message->id, [$f->owner], 0);
        $deliveries = $f->campaigns()->queue($message->id, [$f->owner], 0, $review['sms_review']);
        return [$message->id, $deliveries[0], $review];
    }

    public function testReviewedSmsUsesExistingBackgroundQueueWithExactTextAndOriginalConsent(): void
    {
        $f = new SmsFixture();
        [$id, $delivery, $audience] = $this->queued($f);
        self::assertSame('sms', $audience['channel']);
        self::assertSame('Eastbound: Check your campus account. Reply STOP to opt out.', $audience['delivery_text']);
        self::assertSame([], $f->sent);
        $background = $f->background();
        $review = $background->review($id);
        self::assertSame($audience['delivery_text'], $review['delivery_text']);
        $background->confirm($id, $review['review_token']);
        self::assertSame([], $f->sent);
        $result = $background->run();
        self::assertSame(1, $result['sent']);
        self::assertCount(1, $f->sent);
        self::assertSame($audience['delivery_text'], $f->sent[0]['message']);
        self::assertSame('accepted', $f->sms()->status($delivery));
        $background->run();
        self::assertCount(1, $f->sent);
        $raw = json_encode($f->sis->sql->rows('sis_campaign_dispatches'), JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('+15005550006', $raw);
        self::assertStringNotContainsString('Check your campus account.', $raw);
    }

    public function testConsentChangeAfterRecipientReviewRefusesWholeQueue(): void
    {
        $f = new SmsFixture();
        $on = $f->verify();
        $f->asStaff();
        $message = $f->campaigns()->create('Notice', 'Check your campus account.', CampaignChannel::Sms);
        $review = $f->campaigns()->reviewRecipients($message->id, [$f->owner], 0);
        $f->asOwner();
        $f->preferences()->stop($f->person, $on['version']);
        $f->sis->clock->time = $f->sis->clock->time->modify('+61 seconds');
        $f->verify();
        $f->asStaff();
        try {
            $f->campaigns()->queue($message->id, [$f->owner], 0, $review['sms_review']);
            self::fail('A replacement consent was silently used.');
        } catch (ConcurrentModificationException) {
            self::assertSame([], $f->sis->sql->rows('sis_deliveries'));
            self::assertSame([], $f->sis->sql->rows('sis_sms_deliveries'));
        }
    }

    public function testProviderOptOutStopsQueuedDeliveryAndStartNeverEnablesConsent(): void
    {
        $f = new SmsFixture();
        [$id, $delivery] = $this->queued($f);
        $background = $f->background();
        $review = $background->review($id);
        $background->confirm($id, $review['review_token']);
        $fields = ['AccountSid' => $f->input()['account_sid'],
            'MessagingServiceSid' => $f->input()['messaging_service_sid'],
            'MessageSid' => 'SM' . str_repeat('1', 32), 'OptOutType' => 'STOP', 'From' => '+15005550006',
            'Body' => 'FICTIONAL PRIVATE INBOUND TEXT'];
        $f->webhook()->receive('inbound', null, $fields, $f->signature('inbound', null, $fields));
        $f->webhook()->receive('inbound', null, $fields, $f->signature('inbound', null, $fields));
        self::assertFalse($f->preferences()->view($f->person)['enabled']);
        $fields['OptOutType'] = 'START';
        $f->webhook()->receive('inbound', null, $fields, $f->signature('inbound', null, $fields));
        self::assertFalse($f->preferences()->view($f->person)['enabled']);
        self::assertSame(0, $background->run()['sent']);
        self::assertSame([], $f->sent);
        self::assertSame('queued', $f->sms()->status($delivery));
        self::assertStringNotContainsString(
            'FICTIONAL PRIVATE INBOUND TEXT',
            json_encode($f->sis->sql->rows('sis_sms_preferences'))
        );
    }

    public function testUncertainSendCannotBeRetriedByWorkerOrProviderStatus(): void
    {
        $f = new SmsFixture();
        [$id, $delivery] = $this->queued($f);
        $background = $f->background();
        $review = $background->review($id);
        $background->confirm($id, $review['review_token']);
        $f->failSend = true;
        $background->run();
        self::assertCount(1, $f->sent);
        $background->run();
        self::assertCount(1, $f->sent);
        self::assertSame('needs_review', $f->sis->sql->one('sis_deliveries', ['id' => $delivery->value])['status']);
        $fields = ['AccountSid' => $f->input()['account_sid'],
            'MessagingServiceSid' => $f->input()['messaging_service_sid'],
            'MessageSid' => 'SM' . str_repeat('f', 32), 'MessageStatus' => 'delivered', 'To' => '+15005550006'];
        $f->webhook()->receive('status', $delivery, $fields, $f->signature('status', $delivery, $fields));
        self::assertSame('delivered', $f->sms()->status($delivery));
        self::assertSame('needs_review', $f->sis->sql->one('sis_deliveries', ['id' => $delivery->value])['status']);
        $background->run();
        self::assertCount(1, $f->sent);
    }

    public function testForgedProviderOptOutIsRefusedWithoutConsentMutation(): void
    {
        $f = new SmsFixture();
        $f->verify();
        $before = $f->records->preference($f->person);
        $fields = ['AccountSid' => $f->input()['account_sid'],
            'MessagingServiceSid' => $f->input()['messaging_service_sid'],
            'MessageSid' => 'SM' . str_repeat('1', 32), 'OptOutType' => 'STOP', 'From' => '+15005550006'];
        try {
            $f->webhook()->receive('inbound', null, $fields, 'forged');
            self::fail('A forged opt-out changed consent.');
        } catch (AccessDeniedException) {
            self::assertSame($before, $f->records->preference($f->person));
        }
    }
}
