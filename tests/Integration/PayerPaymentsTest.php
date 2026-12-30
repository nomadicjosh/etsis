<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Payments\ValueObject\ReceiptChoice;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\PaymentGatewayFixture;

final class PayerPaymentsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . "/Support/PaymentGatewayFixture.php";
    }
    private function configured(): array
    {
        $g = new PaymentGatewayFixture();
        [$account, $checkout] = $g->charged();
        $g->sis->sql->update(
            "users",
            ["email" => "student@example.invalid"],
            ["user_id" => $g->sis->access->actor->value],
        );
        $review = $g->sis->payerLinks()->review($account, 0, "regenerate");
        $g->sis->payerLinks()->confirm($review["review_token"]);
        $link = $g->sis->payerLinks()->view($account);
        $token = parse_url($link["url"], PHP_URL_FRAGMENT);
        $payers = $g->payers($checkout);
        $cookie = $payers->exchange($token);
        return [
            "g" => $g,
            "account" => $account,
            "checkout" => $checkout,
            "payers" => $payers,
            "cookie" => $cookie,
            "token" => $token,
        ];
    }
    public function testPayerCheckoutIsPrivatePartialAndUsesTheExistingCaptureBoundary(): void
    {
        $f = $this->configured();
        $g = $f["g"];
        $payers = $f["payers"];
        $before = $payers->state($f["cookie"]);
        self::assertSame(12345, $before["available_minor"]);
        self::assertArrayNotHasKey("student_id", $before);
        self::assertArrayNotHasKey("owner_id", $before);
        $url = $payers->checkout(
            $f["cookie"],
            3456,
            new ReceiptChoice(true, true, "payer@example.invalid"),
        );
        self::assertStringStartsWith("https://checkout.stripe.com/", $url);
        self::assertSame(
            $url,
            $payers->checkout(
                $f["cookie"],
                3456,
                new ReceiptChoice(true, true, "payer@example.invalid"),
            ),
        );
        self::assertTrue($payers->state($f["cookie"])["can_resume"]);
        self::assertSame($url, $payers->resume($f["cookie"]));
        self::assertCount(1, $g->sis->sql->rows("sis_portal_payments"));
        self::assertCount(0, $g->sis->sql->rows("sis_payment_receipts"));
        self::assertSame(1, $g->campus->worker($g->gateway)->run()["done"]);
        $paid = $payers->state($f["cookie"]);
        self::assertSame("paid", $paid["payment"]["state"]);
        self::assertSame(3456, $paid["payment"]["received_minor"]);
        self::assertSame(8889, $paid["due_minor"]);
        self::assertCount(2, $g->sis->sql->rows("sis_payment_receipts"));
        $root = $g->sis->accounts->get(
            new \Domain\Finance\ValueObject\AccountId($f["account"]->value),
        );
        $entry = array_values(
            array_filter(
                $root->entries(),
                static fn(array $e): bool => $e["type"] === "payment",
            ),
        )[0];
        self::assertSame("payer", $entry["payment_origin"]);
    }
    public function testCheckoutPageReadReturnsTheOpenedPageAndRecordsNothing(): void
    {
        $f = $this->configured();
        $g = $f["g"];
        $payers = $f["payers"];
        try {
            $payers->checkoutUrl($f["cookie"]);
            self::fail("A session without an opened checkout has no page.");
        } catch (\DomainException) {
            self::assertCount(0, $g->sis->sql->rows("sis_portal_payments"));
        }
        $url = $payers->checkout($f["cookie"], 3456, new ReceiptChoice());
        $tables = ["sis_portal_payments", "sis_audit", "sis_history_events", "sis_history_operations"];
        $before = array_map(static fn(string $t): array => $g->sis->sql->rows($t), $tables);
        self::assertSame($url, $payers->checkoutUrl($f["cookie"]));
        self::assertSame($before, array_map(static fn(string $t): array => $g->sis->sql->rows($t), $tables));
        try {
            $payers->checkoutUrl($f["cookie"] . "x");
            self::fail("A forged session read another checkout.");
        } catch (\Domain\Shared\Exception\AccessDeniedException) {
            self::assertTrue(true);
        }
        self::assertSame(1, $g->campus->worker($g->gateway)->run()["done"]);
        $this->expectException(\DomainException::class);
        $payers->checkoutUrl($f["cookie"]);
    }
    public function testRegenerationRevokesNewAccessButDoesNotAbandonAnEarlierAuthorization(): void
    {
        $f = $this->configured();
        $g = $f["g"];
        $payers = $f["payers"];
        $payers->checkout($f["cookie"], 1000, new ReceiptChoice());
        $r = $g->sis->payerLinks()->review($f["account"], 1, "regenerate");
        $g->sis->payerLinks()->confirm($r["review_token"]);
        try {
            $payers->exchange($f["token"]);
            self::fail("The replaced link was still usable.");
        } catch (\Domain\Shared\Exception\AccessDeniedException) {
            self::assertTrue(true);
        }
        try {
            $payers->checkout($f["cookie"], 1000, new ReceiptChoice());
            self::fail("A revoked browser grant started another checkout.");
        } catch (\Domain\Shared\Exception\AccessDeniedException) {
            self::assertTrue(true);
        }
        self::assertSame(1, $g->campus->worker($g->gateway)->run()["done"]);
        $state = $payers->state($f["cookie"]);
        self::assertFalse($state["access_active"]);
        self::assertNull($state["due_minor"]);
        self::assertSame("paid", $state["payment"]["state"]);
        self::assertFalse($state["can_next"]);
        self::assertFalse($state["can_resume"]);
    }
    public function testAReusableLinkRemainsTiedToItsPastTermAndCanPayAfterTermEnd(): void
    {
        $f = $this->configured();
        $g = $f["g"];
        $s = $g->sis;
        $term = $s->registration->term(
            $s->accounts
                ->get(
                    new \Domain\Finance\ValueObject\AccountId(
                        $f["account"]->value,
                    ),
                )
                ->termId(),
        );
        $s->clock->time = $term->dates->end->modify("+1 day")->setTime(12, 0);
        $first = $s->clock->now()->format("Y-m-d");
        $last = $s->clock->now()->modify("+20 days")->format("Y-m-d");
        $r = $s
            ->studentLedger()
            ->reviewPeriod(
                "USD",
                "Fictional later accounting period",
                $first,
                $last,
                "Fictional posting after academic term end.",
            );
        $s->studentLedger()->confirm($r["review_token"]);
        $cookie = $f["payers"]->exchange($f["token"]);
        $f["payers"]->checkout($cookie, 2000, new ReceiptChoice());
        self::assertSame(1, $g->campus->worker($g->gateway)->run()["done"]);
        self::assertSame(
            "paid",
            $f["payers"]->state($cookie)["payment"]["state"],
        );
        self::assertSame(
            $term->id->value,
            $s->paymentSharing()->load("link", $f["account"])["definition"][
                "term_id"
            ],
        );
    }
    public function testOwnerCheckoutDoesNotExposeOrReuseAnotherPayerSession(): void
    {
        $f = $this->configured();
        $g = $f["g"];
        $public = $f["payers"]->checkout(
            $f["cookie"],
            1000,
            new ReceiptChoice(),
        );
        $own = $f["checkout"]->checkout(
            EntityId::generate(),
            $f["account"],
            2000,
            new ReceiptChoice(),
        );
        self::assertCount(2, $g->sis->sql->rows("sis_portal_payments"));
        $rows = $g->sis->sql->rows("sis_portal_payments");
        self::assertNotSame($rows[0]["session_id"], $rows[1]["session_id"]);
        self::assertNotSame(
            $rows[0]["payer_link_id"],
            $rows[1]["payer_link_id"],
        );
        $again = $f["checkout"]->checkout(
            EntityId::generate(),
            $f["account"],
            2000,
            new ReceiptChoice(),
        );
        self::assertSame($own, $again);
        self::assertSame(["amount_minor" => 2000, 'collection' => 'card'], $f["checkout"]->pending($f["account"]));
        self::assertSame($own, $f["checkout"]->resume($f["account"]));
        self::assertSame(2, $g->campus->worker($g->gateway)->run(2)["done"]);
    }
    public function testUnknownMailOutcomeIsNotAutomaticallyRepeatedAndStaffCanReviewAResend(): void
    {
        $f = $this->configured();
        $g = $f["g"];
        $s = $g->sis;
        $f["payers"]->checkout(
            $f["cookie"],
            1000,
            new ReceiptChoice(false, true, "payer@example.invalid"),
        );
        $g->campus->worker($g->gateway)->run();
        $mail = new class implements \Domain\Communications\Service\MailTransport
        {
            public int $calls = 0;
            public bool $fail = true;
            public array $messages = [];
            public function assertReady(): void
            {
            }
            public function send(
                EntityId $delivery,
                string $recipient,
                string $subject,
                string $body,
            ): void {
                $this->calls++;
                $this->messages[] = [$recipient, $subject, $body];
                if ($this->fail) {
                    throw new \RuntimeException(
                        "Fictional uncertain provider reply.",
                    );
                }
            }
        };
        $worker = new \Domain\Payments\Service\PaymentReceiptWorker(
            $s->paymentSharing()->records,
            $s->paymentReceipts(),
            $mail,
            $s->transactions,
            $s->clock,
        );
        self::assertSame(1, $worker->run()["review"]);
        self::assertSame(0, $worker->run()["examined"]);
        self::assertSame(1, $mail->calls);
        $row = $s->sql->rows("sis_payment_receipts")[0];
        self::assertSame("uncertain", $row["status"]);
        $r = $s
            ->paymentReceipts()
            ->reviewResend(
                new EntityId($row["id"]),
                (int) $row["version"],
                "Fictional explicit resend after review.",
            );
        $service = $s->paymentReceipts();
        try {
            $service->resendStatus($r['review_token']);
            self::fail('An unconfirmed proof cannot authorize a resend through a read.');
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame([$row], $s->sql->rows('sis_payment_receipts'));
        }
        try {
            $service->resent($r['review_token']);
            self::fail('An unconfirmed resend has no result.');
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
            self::assertSame([$row], $s->sql->rows('sis_payment_receipts'));
        }
        $accepted = $service->confirmResend($r['review_token']);
        $tables = ['sis_payment_receipts', 'sis_audit', 'sis_history_events', 'sis_history_operations'];
        $before = array_map(static fn(string $t): array => $s->sql->rows($t), $tables);
        self::assertSame($accepted, $service->resent($r['review_token']));
        self::assertSame($before, array_map(static fn(string $t): array => $s->sql->rows($t), $tables));
        $pending = $s->sql->rows('sis_payment_receipts');
        $saved = $service->resendStatus($r['review_token']);
        self::assertSame('queued', $saved['status']);
        foreach (['receipt_id', 'payment_id', 'attempt_id', 'role'] as $key) {
            self::assertSame($r[$key], $saved[$key]);
        }
        self::assertGreaterThan($r['version'], $saved['version']);
        self::assertSame($pending, $s->sql->rows('sis_payment_receipts'));
        $mail->fail = false;
        self::assertSame(1, $worker->run()["sent"]);
        $sent = $s->sql->rows('sis_payment_receipts');
        $s->clock->time = $s->clock->time->modify('+1 day');
        self::assertSame('sent', $service->resendStatus($r['review_token'])['status']);
        self::assertSame($sent, $s->sql->rows('sis_payment_receipts'));
        self::assertSame(0, $worker->run()['examined']);
        self::assertSame("payer@example.invalid", $mail->messages[1][0]);
        self::assertStringContainsString("USD 10.00", $mail->messages[1][2]);
        self::assertStringNotContainsString($f["token"], $mail->messages[1][2]);
        self::assertStringNotContainsString("cs_", $mail->messages[1][2]);
        $s->access->actor = $s->user();
        $this->expectException(\Domain\Shared\Exception\AccessDeniedException::class);
        $service->resent($r['review_token']);
    }
    public function testAnUnreadyTransportDefersAndALostWorkerLeavesItsReceiptForReviewWithoutSending(): void
    {
        $f = $this->configured();
        $g = $f["g"];
        $s = $g->sis;
        $f["payers"]->checkout(
            $f["cookie"],
            1000,
            new ReceiptChoice(false, true, "payer@example.invalid"),
        );
        $g->campus->worker($g->gateway)->run();
        $mail = new class implements \Domain\Communications\Service\MailTransport
        {
            public int $calls = 0;
            public bool $ready = false;
            public function assertReady(): void
            {
                if (!$this->ready) {
                    throw new \RuntimeException("Fictional transport not configured yet.");
                }
            }
            public function send(EntityId $delivery, string $recipient, string $subject, string $body): void
            {
                $this->calls++;
            }
        };
        $worker = new \Domain\Payments\Service\PaymentReceiptWorker(
            $s->paymentSharing()->records,
            $s->paymentReceipts(),
            $mail,
            $s->transactions,
            $s->clock,
        );
        $queued = $s->sql->rows("sis_payment_receipts");
        self::assertSame("queued", $queued[0]["status"]);
        // A transport that is not ready defers the whole batch without claiming or spending an attempt.
        self::assertSame(1, $worker->run()["disabled"]);
        self::assertSame($queued, $s->sql->rows("sis_payment_receipts"));
        // A worker claims the receipt and dies before sending or saving its outcome.
        $claimed = $s->transactions->run(
            fn() => $s->paymentSharing()->records->claimReceipt($s->clock->now()->getTimestamp()),
        );
        self::assertSame("sending", $claimed["status"]);
        $mail->ready = true;
        self::assertSame(0, $worker->run()["examined"], "A live lease must not be taken over.");
        $s->clock->time = $s->clock->time->modify("+91 seconds");
        // After the lease the receipt is held for staff review; it is never sent again automatically.
        self::assertSame(1, $worker->run()["review"]);
        self::assertSame(0, $mail->calls);
        self::assertSame("uncertain", $s->sql->rows("sis_payment_receipts")[0]["status"]);
        self::assertSame(0, $worker->run()["examined"], "A held receipt waits for an explicit reviewed resend.");
        self::assertSame(0, $mail->calls);
    }

    public function testStaffRolesCannotCopyAnotherStudentsPayerLink(): void
    {
        $f = $this->configured();
        $s = $f["g"]->sis;
        $s->access->actor = $s->user();
        $this->expectException(
            \Domain\Shared\Exception\AccessDeniedException::class,
        );
        $s->payerLinks()->view($f["account"]);
    }
    public function testBrowserSessionExpiresWithoutExpiringTheOriginalTermAccountLink(): void
    {
        $f = $this->configured();
        $f["g"]->sis->clock->time = $f["g"]->sis->clock
            ->now()
            ->modify("+13 hours");
        try {
            $f["payers"]->state($f["cookie"]);
            self::fail("Expired browser session was accepted.");
        } catch (\Domain\Shared\Exception\AccessDeniedException) {
            self::assertTrue(true);
        }
        $fresh = $f["payers"]->exchange($f["token"]);
        self::assertTrue($f["payers"]->state($fresh)["can_start"]);
    }
    public function testLinkAndReceiptIntentAreProtectedAndNoContactsOrBodiesEnterTheWorkQueue(): void
    {
        $f = $this->configured();
        $g = $f["g"];
        $f["payers"]->checkout(
            $f["cookie"],
            1000,
            new ReceiptChoice(true, true, "payer@example.invalid"),
        );
        $g->campus->worker($g->gateway)->run();
        $events = json_encode(
            $g->sis->sql->rows("sis_history_events"),
            JSON_THROW_ON_ERROR,
        );
        $jobs = json_encode(
            $g->sis->sql->rows("sis_payment_receipts"),
            JSON_THROW_ON_ERROR,
        );
        foreach (
            [
                "payer@example.invalid",
                "student@example.invalid",
                substr($f["token"], 27),
            ] as $secret
        ) {
            self::assertStringNotContainsString($secret, $events);
            self::assertStringNotContainsString($secret, $jobs);
        }
        self::assertStringNotContainsString("Your online payment", $jobs);
    }
    public function testAChangedPayerAmountOrReceiptChoiceCannotReuseAnotherCheckoutIntent(): void
    {
        $f = $this->configured();
        $f["payers"]->checkout($f["cookie"], 1000, new ReceiptChoice());
        try {
            $f["payers"]->checkout($f["cookie"], 999, new ReceiptChoice());
            self::fail("Changed amount reused a checkout.");
        } catch (\DomainException) {
            self::assertTrue(true);
        }
        try {
            $f["payers"]->checkout(
                $f["cookie"],
                1000,
                new ReceiptChoice(false, true, "payer@example.invalid"),
            );
            self::fail("Changed recipient reused a checkout.");
        } catch (\DomainException) {
            self::assertTrue(true);
        }
        self::assertCount(1, $f["g"]->sis->sql->rows("sis_payment_checkouts"));
    }
    public function testDisabledDeliveryLeavesRequestedReceiptJobsUntouched(): void
    {
        $f = $this->configured();
        $s = $f["g"]->sis;
        $f["payers"]->checkout(
            $f["cookie"],
            1000,
            new ReceiptChoice(false, true, "payer@example.invalid"),
        );
        $f["g"]->campus->worker($f["g"]->gateway)->run();
        $before = $s->sql->rows("sis_payment_receipts");
        $mail = new class implements \Domain\Communications\Service\MailTransport
        {
            public function assertReady(): void
            {
                throw new \DomainException("Fictional delivery disabled.");
            }
            public function send(
                EntityId $delivery,
                string $recipient,
                string $subject,
                string $body,
            ): void {
                throw new \LogicException("Unexpected transport use.");
            }
        };
        $worker = new \Domain\Payments\Service\PaymentReceiptWorker(
            $s->paymentSharing()->records,
            $s->paymentReceipts(),
            $mail,
            $s->transactions,
            $s->clock,
        );
        self::assertSame(1, $worker->run()["disabled"]);
        self::assertSame($before, $s->sql->rows("sis_payment_receipts"));
    }
    public function testFailedRequiredAuditCannotLeaveAPayerLinkOrPartialCheckout(): void
    {
        $f = $this->configured();
        $s = $f["g"]->sis;
        $r = $s->payerLinks()->review($f["account"], 1, "regenerate");
        $tables = [
            "sis_history_events",
            "sis_payer_links",
            "sis_payment_checkouts",
            "sis_portal_payments",
        ];
        $before = array_map($s->sql->rows(...), $tables);
        $audit = $this->createStub(\Domain\Audit\Repository\AuditTrail::class);
        $audit
            ->method("record")
            ->willThrowException(
                new \RuntimeException("Fictional link audit failure."),
            );
        try {
            $s->payerLinks($audit)->confirm($r["review_token"]);
            self::fail("Failed audit committed a link.");
        } catch (\RuntimeException $e) {
            self::assertSame("Fictional link audit failure.", $e->getMessage());
        }
        self::assertSame($before, array_map($s->sql->rows(...), $tables));
    }
    public function testReceiptUsesActualReducedCaptureRatherThanTheRequestedAmount(): void
    {
        $f = $this->configured();
        $g = $f["g"];
        $f["payers"]->checkout($f["cookie"], 3456, new ReceiptChoice(false, true, "payer@example.invalid"));
        $account = new \Domain\Finance\ValueObject\AccountId($f["account"]->value);
        $g->sis->finance()->post(
            $account,
            EntityId::generate(),
            \Domain\Finance\Enum\EntryType::Payment,
            new \Domain\Finance\ValueObject\Money(12000, "USD"),
            $g->sis->accounts->get($account)->playhead(),
            "Fictional independent receipt before collection."
        );
        self::assertSame(1, $g->campus->worker($g->gateway)->run()["done"]);
        $job = $g->sis->sql->rows("sis_payment_receipts")[0];
        $message = $g->sis->paymentReceipts()->message($job);
        self::assertSame(345, $f["payers"]->state($f["cookie"])["payment"]["received_minor"]);
        self::assertStringContainsString("USD 3.45", $message["body"]);
        self::assertStringNotContainsString("34.56", $message["body"]);
    }
    public function testReceiptWaitsForActualPostingAfterReceivedFundsRecovery(): void
    {
        $f = $this->configured();
        $g = $f["g"];
        $f["payers"]->checkout($f["cookie"], 1000, new ReceiptChoice(true, true, "payer@example.invalid"));
        $g->client->onPerform = static function () use ($g): void {
            $g->sis->clock->time = $g->sis->clock->time->modify("+1 month");
        };
        self::assertSame(1, $g->campus->worker($g->gateway)->run()["waiting"]);
        self::assertCount(0, $g->sis->sql->rows("sis_payment_receipts"));
        $r = $g->sis->studentLedger()->reviewPeriod(
            "USD",
            "Fictional next period",
            "2026-09-01",
            "2026-09-30",
            "Fictional recovery before issuing payment receipts."
        );
        $g->sis->studentLedger()->confirm($r["review_token"]);
        $g->sis->clock->time = $g->sis->clock->time->modify("+61 seconds");
        self::assertSame(1, $g->campus->worker($g->gateway)->run()["done"]);
        self::assertCount(2, $g->sis->sql->rows("sis_payment_receipts"));
    }
}
